<?php

namespace App\Http\Controllers\Reports;

use App\Enums\Accounts\AccountType;
use App\Enums\Accounts\Permission;
use App\Enums\Reports\Period;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Accounts\ViewerPresenter;
use App\Services\Reports\DashboardReports;
use App\Services\Reports\ReportPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /** Where /dashboard sends each account, by its type and what it may open. */
    public function index(Request $request): RedirectResponse
    {
        $route = $this->homeRoute($request->user());

        abort_if($route === null, 403);

        return redirect()->route($route);
    }

    public function faculty(Request $request, DashboardReports $reports, ViewerPresenter $viewer): Response
    {
        $period = ReportPeriod::for(Period::fromInput($this->queryString($request, 'period')));

        return Inertia::render('reports/faculty', [
            'viewer' => $viewer->for($request->user(), 'faculty'),
            'dashboard' => $reports->faculty($period),
            'testControls' => $this->testControlsEnabled(),
        ]);
    }

    public function admin(Request $request, DashboardReports $reports, ViewerPresenter $viewer): Response
    {
        $period = ReportPeriod::for(Period::fromInput($this->queryString($request, 'period')));

        return Inertia::render('reports/admin', [
            'viewer' => $viewer->for($request->user(), 'admin'),
            'testControls' => $this->testControlsEnabled(),
            // Closures are only evaluated when requested, so the 30-second occupancy poll
            // does not recompute the whole report.
            'dashboard' => fn () => $reports->admin($period),
            'occupancy' => fn () => $reports->occupancy(),
        ]);
    }

    public function print(Request $request, DashboardReports $reports, ViewerPresenter $viewer, string $role): Response
    {
        $user = $request->user();
        $dashboard = $role === 'admin' ? Permission::ViewAdminDashboard : Permission::ViewFacultyDashboard;

        abort_unless(
            $user->hasPermission($dashboard) && $user->hasPermission(Permission::ExportReports),
            403,
        );

        $period = ReportPeriod::for(Period::fromInput($this->queryString($request, 'period')));

        return Inertia::render('reports/print', [
            'report' => $reports->printable($role, $period, $viewer->for($user, $role)),
        ]);
    }

    /** The first place this account may go: its own home, the other dashboard, then Accounts. */
    private function homeRoute(User $user): ?string
    {
        $candidates = match ($user->account_type) {
            AccountType::Admin => [
                [Permission::ViewAdminDashboard, 'reports.admin'],
                [Permission::ViewFacultyDashboard, 'reports.faculty'],
            ],
            AccountType::Faculty => [
                [Permission::ViewFacultyDashboard, 'reports.faculty'],
                [Permission::ViewAdminDashboard, 'reports.admin'],
            ],
            AccountType::Guard => [
                [Permission::UseGuardScreen, 'gate.guard'],
            ],
        };

        $candidates[] = [Permission::ViewAccounts, 'accounts.index'];

        foreach ($candidates as [$permission, $route]) {
            if ($user->hasPermission($permission)) {
                return $route;
            }
        }

        return null;
    }

    /** Development-only controls (the View as switch). Hidden in production. */
    private function testControlsEnabled(): bool
    {
        return ! app()->isProduction();
    }

    /** A repeated or array parameter (?period[]=x) is treated as missing. */
    private function queryString(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) ? $value : null;
    }
}
