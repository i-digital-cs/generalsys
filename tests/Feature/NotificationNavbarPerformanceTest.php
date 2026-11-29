<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * P1: unread badge + latest-five navbar behavior stay correct after unread index.
 */
class NotificationNavbarPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_unread_count_and_latest_five_ordering_remain_accurate(): void
    {
        $manager = User::factory()->manager()->create([
            'language_preference' => 'en',
        ]);

        $now = Carbon::parse('2026-11-23 12:00:00');
        $this->insertNotification($manager, 'older', $now->copy()->subMinutes(10), null);
        $this->insertNotification($manager, 'mid', $now->copy()->subMinutes(5), null);
        $readId = $this->insertNotification($manager, 'read-one', $now->copy()->subMinutes(3), $now);
        $this->insertNotification($manager, 'newest', $now->copy()->subMinute(), null);

        $other = User::factory()->employee()->create();
        $this->insertNotification($other, 'other-user', $now, null);

        $this->assertSame(3, $manager->fresh()->unreadNotifications()->count());

        $latest = $manager->fresh()->notifications()->limit(5)->get();
        $this->assertCount(4, $latest);
        $this->assertSame(
            ['newest', 'read-one', 'mid', 'older'],
            $latest->map(fn ($n) => $n->data['kind'] ?? null)->all()
        );

        $manager->unreadNotifications->markAsRead();
        $this->assertSame(0, $manager->fresh()->unreadNotifications()->count());
        $this->assertNotNull(
            DB::table('notifications')->where('id', $readId)->value('read_at')
        );
    }

    public function test_authenticated_layout_renders_unread_badge_without_changing_counts(): void
    {
        $manager = User::factory()->manager()->create([
            'language_preference' => 'en',
        ]);
        $this->insertNotification($manager, 'badge-a', now()->subMinutes(2), null);
        $this->insertNotification($manager, 'badge-b', now()->subMinute(), null);

        $before = $manager->fresh()->unreadNotifications()->count();
        $this->assertSame(2, $before);

        $this->actingAs($manager)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('bi-bell', false)
            ->assertSee('2', false);

        $this->assertSame($before, $manager->fresh()->unreadNotifications()->count());
    }

    public function test_mark_all_read_route_clears_unread_badge_count(): void
    {
        $manager = User::factory()->manager()->create();
        $this->insertNotification($manager, 'a', now()->subMinutes(2), null);
        $this->insertNotification($manager, 'b', now()->subMinute(), null);
        $this->assertSame(2, $manager->fresh()->unreadNotifications()->count());

        $this->actingAs($manager)
            ->post(route('notifications.read-all'))
            ->assertRedirect();

        $this->assertSame(0, $manager->fresh()->unreadNotifications()->count());
    }

    private function insertNotification(User $user, string $kind, Carbon $createdAt, ?Carbon $readAt): string
    {
        $id = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $id,
            'type' => 'App\\Notifications\\DatabaseTestNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => json_encode([
                'kind' => $kind,
                'url' => '/dashboard',
            ], JSON_THROW_ON_ERROR),
            'read_at' => $readAt,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        return $id;
    }
}
