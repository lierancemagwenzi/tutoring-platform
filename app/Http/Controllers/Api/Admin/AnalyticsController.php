<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\SiteVisit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Site analytics for the admin dashboard, over an inclusive range of South
 * African calendar days.
 *
 *  - loads:           every full page load
 *  - visitors:        unique browsers (anonymous ID in localStorage)
 *  - logged_in:       visitors who were signed in at some point that period
 *  - returning:       visitors who had already visited on an earlier day
 *  - signups:         students and tutors who registered in the period, each
 *                     credited to the first ad source their browser arrived
 *                     with (see signupsBySource)
 */
class AnalyticsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $to = $data['to'] ?? SiteVisit::today();
        $from = $data['from'] ?? CarbonImmutable::parse($to)->subDays(29)->toDateString();
        $inRange = fn () => SiteVisit::query()->whereBetween('visited_on', [$from, $to]);

        // One row per visitor per day — everything except sources is built from these.
        $visitorDays = $inRange()
            ->selectRaw('visited_on, visitor_id, COUNT(*) as loads, MAX(CASE WHEN user_id IS NULL THEN 0 ELSE 1 END) as logged_in')
            ->groupBy('visited_on', 'visitor_id')
            ->get();

        // Each visitor's first-ever visit day (all time, not just this range).
        $firstSeen = SiteVisit::query()
            ->whereIn('visitor_id', $inRange()->select('visitor_id'))
            ->selectRaw('visitor_id, MIN(visited_on) as first_seen')
            ->groupBy('visitor_id')
            ->pluck('first_seen', 'visitor_id')
            ->map(fn ($day) => substr((string) $day, 0, 10));

        $totals = $this->bucket();
        $daily = [];
        $weekly = [];

        foreach (CarbonPeriod::create($from, $to) as $day) {
            $daily[$day->toDateString()] = $this->bucket();
            $weekly[$day->copy()->startOfWeek()->toDateString()] ??= $this->bucket();
        }

        foreach ($visitorDays as $row) {
            $day = substr((string) $row->visited_on, 0, 10);
            $week = CarbonImmutable::parse($day)->startOfWeek()->toDateString();
            $visit = [
                'visitor' => $row->visitor_id,
                'loads' => (int) $row->loads,
                'logged_in' => (bool) $row->logged_in,
                'returning' => $firstSeen[$row->visitor_id] < $day,
            ];

            $this->add($totals, $visit);
            $this->add($daily[$day], $visit);
            $this->add($weekly[$week], $visit);
        }

        $sources = $inRange()
            ->selectRaw("COALESCE(ref, 'direct') as source, COUNT(*) as loads, COUNT(DISTINCT visitor_id) as visitors, COUNT(DISTINCT CASE WHEN user_id IS NOT NULL THEN visitor_id END) as logged_in")
            ->groupBy(DB::raw("COALESCE(ref, 'direct')"))
            ->get()
            ->mapWithKeys(fn ($row) => [$row->source => [
                'source' => $row->source,
                'loads' => (int) $row->loads,
                'visitors' => (int) $row->visitors,
                'logged_in' => (int) $row->logged_in,
                'signups' => 0,
            ]])
            ->all();

        // A source can have sign-ups but no visits in range (clicked the ad
        // last month, registered this month), so it may need its own row.
        $signups = $this->signupsBySource($from, $to);
        foreach ($signups as $source => $count) {
            $sources[$source] ??= ['source' => $source, 'loads' => 0, 'visitors' => 0, 'logged_in' => 0, 'signups' => 0];
            $sources[$source]['signups'] = $count;
        }

        usort($sources, fn ($a, $b) => [$b['loads'], $b['signups'], $a['source']] <=> [$a['loads'], $a['signups'], $b['source']]);

        return response()->json([
            'from' => $from,
            'to' => $to,
            'totals' => [...$this->summarise($totals), 'signups' => array_sum($signups)],
            'daily' => $this->series($daily, 'date'),
            'weekly' => $this->series($weekly, 'week_start'),
            'sources' => $sources,
        ]);
    }

    /**
     * Students and tutors who registered between $from and $to (South
     * African days), counted by where they came from.
     *
     * Registering signs the browser in, which tags that day's visits with the
     * new user's ID; through that browser's anonymous visitor ID we find the
     * first visit, up to the sign-up day, that arrived with an ad source.
     * No tagged visit = "direct".
     *
     * @return array<string, int>
     */
    private function signupsBySource(string $from, string $to): array
    {
        $users = User::query()
            ->where('role', '!=', UserRole::Admin)
            ->whereBetween('created_at', [
                CarbonImmutable::parse($from, SiteVisit::TIMEZONE)->startOfDay()->setTimezone(config('app.timezone')),
                CarbonImmutable::parse($to, SiteVisit::TIMEZONE)->endOfDay()->setTimezone(config('app.timezone')),
            ])
            ->get(['id', 'created_at']);

        $visitorsByUser = SiteVisit::query()
            ->whereIn('user_id', $users->pluck('id'))
            ->distinct()
            ->get(['user_id', 'visitor_id'])
            ->groupBy('user_id')
            ->map(fn ($rows) => $rows->pluck('visitor_id')->all());

        // Oldest first, so the first match per user is their first touch.
        $taggedVisits = SiteVisit::query()
            ->whereIn('visitor_id', $visitorsByUser->flatten()->unique())
            ->whereNotNull('ref')
            ->orderBy('visited_on')
            ->orderBy('id')
            ->get(['visitor_id', 'ref', 'visited_on']);

        $counts = [];
        foreach ($users as $user) {
            $signedUpOn = $user->created_at->setTimezone(SiteVisit::TIMEZONE)->toDateString();
            $visitors = $visitorsByUser[$user->id] ?? [];

            $first = $taggedVisits->first(fn ($visit) => in_array($visit->visitor_id, $visitors, true)
                && substr((string) $visit->visited_on, 0, 10) <= $signedUpOn);

            $source = $first?->ref ?? 'direct';
            $counts[$source] = ($counts[$source] ?? 0) + 1;
        }

        return $counts;
    }

    private function bucket(): array
    {
        return ['loads' => 0, 'visitors' => [], 'logged_in' => [], 'returning' => []];
    }

    private function add(array &$bucket, array $visit): void
    {
        $bucket['loads'] += $visit['loads'];
        $bucket['visitors'][$visit['visitor']] = true;

        if ($visit['logged_in']) {
            $bucket['logged_in'][$visit['visitor']] = true;
        }

        if ($visit['returning']) {
            $bucket['returning'][$visit['visitor']] = true;
        }
    }

    private function summarise(array $bucket): array
    {
        return [
            'loads' => $bucket['loads'],
            'visitors' => count($bucket['visitors']),
            'logged_in' => count($bucket['logged_in']),
            'returning' => count($bucket['returning']),
        ];
    }

    private function series(array $buckets, string $key): array
    {
        $rows = [];
        foreach ($buckets as $start => $bucket) {
            $rows[] = [$key => $start, ...$this->summarise($bucket)];
        }

        return array_reverse($rows); // most recent first
    }
}
