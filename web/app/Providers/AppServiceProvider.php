<?php

namespace App\Providers;

use App\Services\IdScan\ConfigUniformProvider;
use App\Services\IdScan\PythonUniformProvider;
use App\Services\IdScan\UniformProvider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use App\Services\Notifications\MockSmsGateway;
use App\Services\Notifications\SemaphoreSmsGateway;
use App\Services\Notifications\SmsGateway;
use App\Services\Reports\FacultyStudentScope;
use App\Services\Reports\MockFacultyStudentScope;
use App\Services\Reports\AbsenceProvider;
use App\Services\Reports\MockAbsenceProvider;
use App\Models\Employee;
use App\Models\Faculty;
use Illuminate\Database\Eloquent\Relations\Relation;
use App\Enums\Accounts\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
    */
    public function register(): void
    {
        $this->app->bind(UniformProvider::class, PythonUniformProvider::class);
        $this->app->bind(SmsGateway::class, fn ($app) => match (config('verifigate.notifications.driver')) {
            'mock' => $app->make(MockSmsGateway::class),
            'semaphore' => $app->make(SemaphoreSmsGateway::class),
            default => throw new InvalidArgumentException(
                'Unsupported NOTIFY_DRIVER: ' . config('verifigate.notifications.driver')
            ),
        });
        $this->app->bind(FacultyStudentScope::class, MockFacultyStudentScope::class);
        $this->app->bind(AbsenceProvider::class, MockAbsenceProvider::class);
    }

    public function boot(): void
    {
        $this->configureDefaults();
        $this->configurePermissions();

        Relation::morphMap([
            'faculty' => Faculty::class,
            'employee' => Employee::class,
        ]);
    }

    /**
     * One Gate ability per permission key, e.g. can:accounts.view.
     */
    protected function configurePermissions(): void
    {
        foreach (Permission::cases() as $permission) {
            Gate::define(
                $permission->value,
                fn (User $user) => $user->hasPermission($permission),
            );
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
