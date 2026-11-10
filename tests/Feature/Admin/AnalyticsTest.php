<?php

namespace Tests\Feature\Admin;

use App\Models\SiteVisit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private const A = '11111111-1111-4111-8111-111111111111';

    private const B = '22222222-2222-4222-8222-222222222222';

    private const C = '33333333-3333-4333-8333-333333333333';

    // ---- Recording -------------------------------------------------------

    public function test_anyone_can_record_a_visit_with_a_normalised_ref(): void
    {
        $this->postJson('/api/visits', ['visitor_id' => self::A, 'ref' => ' Instagram ', 'path' => '/login'])
            ->assertNoContent();

        $visit = SiteVisit::sole();
        $this->assertSame('instagram', $visit->ref);
        $this->assertSame('/login', $visit->path);
        $this->assertNull($visit->user_id);
        $this->assertSame(SiteVisit::today(), $visit->visited_on);
    }

    public function test_a_visit_without_a_ref_is_stored_as_direct(): void
    {
        $this->postJson('/api/visits', ['visitor_id' => self::A])->assertNoContent();

        $this->assertNull(SiteVisit::sole()->ref);
    }

    public function test_visit_requires_a_valid_visitor_id(): void
    {
        $this->postJson('/api/visits', ['visitor_id' => 'nope'])->assertUnprocessable();
        $this->assertSame(0, SiteVisit::count());
    }

    public function test_a_signed_in_page_load_is_attributed_to_the_user(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->postJson('/api/visits', ['visitor_id' => self::A])->assertNoContent();

        $this->assertSame($user->id, SiteVisit::sole()->user_id);
    }

    public function test_admin_page_loads_are_not_recorded(): void
    {
        $token = User::factory()->admin()->create()->createToken('test')->plainTextToken;

        $this->withToken($token)->postJson('/api/visits', ['visitor_id' => self::A])->assertNoContent();

        $this->assertSame(0, SiteVisit::count());
    }

    public function test_logging_in_marks_todays_anonymous_visits_as_logged_in(): void
    {
        $this->visit(self::A, null, SiteVisit::today());
        $this->visit(self::A, null, '2026-01-01'); // an earlier day stays anonymous
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/visits/login', ['visitor_id' => self::A])->assertNoContent();

        $this->assertSame($user->id, SiteVisit::where('visited_on', SiteVisit::today())->sole()->user_id);
        $this->assertNull(SiteVisit::where('visited_on', '2026-01-01')->sole()->user_id);
    }

    public function test_logging_in_with_no_visit_today_records_one(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/visits/login', ['visitor_id' => self::A])->assertNoContent();

        $this->assertSame($user->id, SiteVisit::sole()->user_id);
    }

    public function test_an_admin_logging_in_removes_their_anonymous_visits_today(): void
    {
        $this->visit(self::A, null, SiteVisit::today());
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson('/api/visits/login', ['visitor_id' => self::A])->assertNoContent();

        $this->assertSame(0, SiteVisit::count());
    }

    // ---- Reporting -------------------------------------------------------

    public function test_admin_sees_daily_weekly_logged_in_and_returning_counts(): void
    {
        $user = User::factory()->create();

        // A: first seen in October, back on Mon 9 Nov (twice) and Tue 10 Nov — returning.
        $this->visit(self::A, 'tiktok', '2026-10-01');
        $this->visit(self::A, 'instagram', '2026-11-09');
        $this->visit(self::A, 'instagram', '2026-11-09', $user->id);
        $this->visit(self::A, null, '2026-11-10');
        // B: new on Sun 8 Nov, back on Mon 9 Nov — returning on the 9th only.
        $this->visit(self::B, 'facebook', '2026-11-08');
        $this->visit(self::B, 'facebook', '2026-11-09');
        // C: new on Tue 10 Nov.
        $this->visit(self::C, 'facebook', '2026-11-10');
        Sanctum::actingAs(User::factory()->admin()->create());

        $response = $this->getJson('/api/admin/analytics?from=2026-11-08&to=2026-11-10');

        $response->assertOk()
            ->assertJsonPath('totals', ['loads' => 6, 'visitors' => 3, 'logged_in' => 1, 'returning' => 2])
            ->assertJsonPath('daily', [
                ['date' => '2026-11-10', 'loads' => 2, 'visitors' => 2, 'logged_in' => 0, 'returning' => 1],
                ['date' => '2026-11-09', 'loads' => 3, 'visitors' => 2, 'logged_in' => 1, 'returning' => 2],
                ['date' => '2026-11-08', 'loads' => 1, 'visitors' => 1, 'logged_in' => 0, 'returning' => 0],
            ])
            // Weeks start Monday: Sun 8 Nov belongs to the week of 2 Nov.
            ->assertJsonPath('weekly', [
                ['week_start' => '2026-11-09', 'loads' => 5, 'visitors' => 3, 'logged_in' => 1, 'returning' => 2],
                ['week_start' => '2026-11-02', 'loads' => 1, 'visitors' => 1, 'logged_in' => 0, 'returning' => 0],
            ])
            ->assertJsonPath('sources', [
                ['source' => 'facebook', 'loads' => 3, 'visitors' => 2, 'logged_in' => 0],
                ['source' => 'instagram', 'loads' => 2, 'visitors' => 1, 'logged_in' => 1],
                ['source' => 'direct', 'loads' => 1, 'visitors' => 1, 'logged_in' => 0],
            ]);
    }

    public function test_days_without_visits_are_reported_as_zero(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson('/api/admin/analytics?from=2026-11-09&to=2026-11-10')
            ->assertOk()
            ->assertJsonCount(2, 'daily')
            ->assertJsonPath('daily.0', ['date' => '2026-11-10', 'loads' => 0, 'visitors' => 0, 'logged_in' => 0, 'returning' => 0]);
    }

    public function test_non_admin_cannot_view_analytics(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/admin/analytics')->assertForbidden();
    }

    private function visit(string $visitor, ?string $ref, string $day, ?int $userId = null): void
    {
        SiteVisit::create(['visitor_id' => $visitor, 'user_id' => $userId, 'ref' => $ref, 'path' => '/', 'visited_on' => $day]);
    }
}
