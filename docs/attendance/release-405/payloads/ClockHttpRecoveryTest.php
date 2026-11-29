<?php

namespace Tests\Feature\Employee;

use App\Models\Attendance;
use App\Models\User;
use App\Services\Auth\PostLoginRedirector;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Clock Out 405 hardening — GET recovery, CSRF resume, no attendance mutation.
 */
class ClockHttpRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->employee = User::factory()->employee()->create([
            'shift_type_default' => Attendance::SHIFT_FULL_TIME,
            'work_start_time' => '10:00',
            'work_end_time' => '18:00',
        ]);

        $this->freezeClockToMorningShift();
    }

    public function test_get_clock_out_redirects_without_mutating_attendance(): void
    {
        $this->actingAs($this->employee)
            ->post(route('employee.clock.in'), $this->withClockGps(['shift_type' => Attendance::SHIFT_FULL_TIME]))
            ->assertRedirect(route('employee.clock'));

        $before = Attendance::where('user_id', $this->employee->id)->firstOrFail();
        $this->assertNull($before->clock_out);

        $this->actingAs($this->employee)
            ->get('/clock/out')
            ->assertRedirect(route('employee.clock'))
            ->assertSessionHas('warning');

        $after = $before->fresh();
        $this->assertNull($after->clock_out);
        $this->assertSame($before->clock_in?->toDateTimeString(), $after->clock_in?->toDateTimeString());
        $this->assertSame(1, Attendance::where('user_id', $this->employee->id)->count());
    }

    public function test_get_clock_in_redirects_without_creating_attendance(): void
    {
        $this->assertSame(0, Attendance::where('user_id', $this->employee->id)->count());

        $this->actingAs($this->employee)
            ->get('/clock/in')
            ->assertRedirect(route('employee.clock'))
            ->assertSessionHas('warning', __('clock.use_button_not_url'));

        $this->assertSame(0, Attendance::where('user_id', $this->employee->id)->count());
    }

    public function test_head_clock_out_does_not_mutate_attendance(): void
    {
        $this->actingAs($this->employee)
            ->post(route('employee.clock.in'), $this->withClockGps(['shift_type' => Attendance::SHIFT_FULL_TIME]));

        $open = Attendance::where('user_id', $this->employee->id)->firstOrFail();

        $this->actingAs($this->employee)
            ->call('HEAD', '/clock/out')
            ->assertRedirect(route('employee.clock'));

        $this->assertNull($open->fresh()->clock_out);
    }

    public function test_guest_get_clock_out_follows_login_redirect(): void
    {
        $this->get('/clock/out')
            ->assertRedirect(route('login'));
    }

    public function test_post_clock_out_named_route_unchanged(): void
    {
        $this->actingAs($this->employee)
            ->post(route('employee.clock.in'), $this->withClockGps(['shift_type' => Attendance::SHIFT_FULL_TIME]));

        Attendance::where('user_id', $this->employee->id)->firstOrFail()
            ->update(['daily_report' => 'Done.']);

        $this->actingAs($this->employee)
            ->post(route('employee.clock.out'), $this->withClockGps())
            ->assertRedirect(route('employee.clock'))
            ->assertSessionHas('success');

        $this->assertNotNull(Attendance::where('user_id', $this->employee->id)->value('clock_out'));
    }

    public function test_duplicate_clock_out_does_not_change_closed_row(): void
    {
        $this->actingAs($this->employee)
            ->post(route('employee.clock.in'), $this->withClockGps(['shift_type' => Attendance::SHIFT_FULL_TIME]));

        Attendance::where('user_id', $this->employee->id)->firstOrFail()
            ->update(['daily_report' => 'Done.']);

        $this->actingAs($this->employee)
            ->post(route('employee.clock.out'), $this->withClockGps())
            ->assertRedirect(route('employee.clock'));

        $closed = Attendance::where('user_id', $this->employee->id)->firstOrFail();
        $outAt = $closed->clock_out?->toDateTimeString();

        $this->actingAs($this->employee)
            ->from(route('employee.clock'))
            ->post(route('employee.clock.out'), $this->withClockGps())
            ->assertSessionHasErrors();

        $this->assertSame($outAt, $closed->fresh()->clock_out?->toDateTimeString());
        $this->assertSame(1, Attendance::where('user_id', $this->employee->id)->count());
    }

    public function test_unauthorized_role_blocked_from_clock_out_get(): void
    {
        $customerCare = User::factory()->create([
            'role' => User::ROLE_CUSTOMER_CARE,
        ]);

        $this->actingAs($customerCare)
            ->get('/clock/out')
            ->assertForbidden();
    }

    public function test_post_login_honors_safe_clock_intended_only(): void
    {
        $redirector = app(PostLoginRedirector::class);

        $this->assertTrue($redirector->isSafeClockResumeUrl(route('employee.clock')));
        $this->assertFalse($redirector->isSafeClockResumeUrl(route('employee.clock.out')));
        $this->assertFalse($redirector->isSafeClockResumeUrl(url('/clock/out')));
        $this->assertFalse($redirector->isSafeClockResumeUrl(url('/admin/dashboard')));

        $this->assertSame(
            route('employee.clock'),
            $redirector->urlFor($this->employee, route('employee.clock')),
        );
        $this->assertSame(
            route('portal.home'),
            $redirector->urlFor($this->employee, url('/clock/out')),
        );
    }

    public function test_clock_csrf_mismatch_sets_safe_intended_and_message(): void
    {
        $this->actingAs($this->employee);

        $request = Request::create('/clock/out', 'POST');
        $session = $this->app['session']->driver();
        $session->start();
        $request->setLaravelSession($session);
        $this->app->instance('request', $request);

        $handler = $this->app->make(ExceptionHandler::class);
        $response = $handler->render($request, new HttpException(419, 'CSRF token mismatch.'));

        $this->assertTrue($response->isRedirect(route('login')));
        $this->assertSame(route('employee.clock'), $session->get('url.intended'));
        $this->assertSame(__('clock.session_expired'), $session->get('error'));
    }

    public function test_arabic_and_english_recovery_messages_exist(): void
    {
        $this->assertNotSame('', __('clock.use_button_not_url', [], 'en'));
        $this->assertNotSame('', __('clock.use_button_not_url', [], 'ar'));
        $this->assertNotSame('', __('clock.session_expired', [], 'en'));
        $this->assertNotSame('', __('clock.session_expired', [], 'ar'));
        $this->assertNotSame(
            __('clock.use_button_not_url', [], 'en'),
            __('clock.use_button_not_url', [], 'ar'),
        );
    }

    public function test_login_resumes_safe_clock_intended_without_auto_punch(): void
    {
        $this->assertSame(0, Attendance::where('user_id', $this->employee->id)->count());

        $response = $this->withSession(['url.intended' => route('employee.clock')])
            ->post(route('login.store'), [
                'email' => $this->employee->email,
                'password' => 'password',
            ]);

        $response->assertRedirect(route('employee.clock'));
        $this->assertSame(0, Attendance::where('user_id', $this->employee->id)->count());
    }

    public function test_login_ignores_unsafe_clock_out_intended(): void
    {
        $this->withSession(['url.intended' => url('/clock/out')])
            ->post(route('login.store'), [
                'email' => $this->employee->email,
                'password' => 'password',
            ])
            ->assertRedirect(route('portal.home'));
    }
}
