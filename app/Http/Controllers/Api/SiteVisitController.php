<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\SiteVisit;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class SiteVisitController extends Controller
{
    private const VISITOR_RULES = ['required', 'uuid'];

    /**
     * Record one page load. Public — the SPA calls it once on boot, passing
     * any ?ref= from the ad link and, if it has one, its bearer token so the
     * load is attributed to the signed-in user.
     */
    public function store(Request $request): Response
    {
        $data = $request->validate([
            'visitor_id' => self::VISITOR_RULES,
            'ref' => ['nullable', 'string', 'max:50'],
            'path' => ['nullable', 'string', 'max:2000'],
        ]);

        $user = $request->user('sanctum');

        // Staff checking the dashboard shouldn't inflate the numbers.
        if ($user?->role === UserRole::Admin) {
            return response()->noContent();
        }

        // Normalise so "Instagram", "instagram " and "INSTAGRAM" count as one source.
        $ref = Str::of($data['ref'] ?? '')->lower()->replaceMatches('/[^a-z0-9_-]/', '')->limit(50, '')->value();

        SiteVisit::create([
            'visitor_id' => strtolower($data['visitor_id']),
            'user_id' => $user?->id,
            'ref' => $ref === '' ? null : $ref,
            'path' => Str::limit($data['path'] ?? '/', 255, ''),
            'visited_on' => SiteVisit::today(),
        ]);

        return response()->noContent();
    }

    /**
     * Called right after a login or registration: marks this browser's
     * visits today as signed in, so the visit counts as "logged in".
     */
    public function login(Request $request): Response
    {
        $data = $request->validate(['visitor_id' => self::VISITOR_RULES]);
        $visitorId = strtolower($data['visitor_id']);
        $user = $request->user();
        $today = SiteVisit::query()->where('visitor_id', $visitorId)->where('visited_on', SiteVisit::today());

        // An admin signing in was anonymous until now — drop those loads.
        if ($user->role === UserRole::Admin) {
            (clone $today)->delete();

            return response()->noContent();
        }

        $updated = (clone $today)->whereNull('user_id')->update(['user_id' => $user->id]);

        // Tab opened on an earlier day and left open — still a visit today.
        if ($updated === 0 && ! (clone $today)->exists()) {
            SiteVisit::create([
                'visitor_id' => $visitorId,
                'user_id' => $user->id,
                'path' => '/login',
                'visited_on' => SiteVisit::today(),
            ]);
        }

        return response()->noContent();
    }
}
