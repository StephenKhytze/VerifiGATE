<?php

namespace App\Http\Controllers\Visitors;

use App\Enums\Visitors\GuardianSort;
use App\Enums\Visitors\GuardianStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Visitors\StoreGuardianRequest;
use App\Http\Requests\Visitors\UpdateGuardianRequest;
use App\Models\Guardian;
use App\Services\Accounts\ViewerPresenter;
use App\Services\Pickup\GuardianFilters;
use App\Services\Pickup\GuardianList;
use App\Services\Pickup\GuardianManager;
use App\Services\Pickup\GuardianNameCheck;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GuardianController extends Controller
{
    public function index(Request $request, GuardianList $guardians, ViewerPresenter $viewer): Response
    {
        $filters = GuardianFilters::fromRequest($request);

        return Inertia::render('visitors/index', [
            'viewer' => $viewer->for($request->user()),
            // The full mobile number only reaches accounts that can edit guardians
            'guardians' => $guardians->paginate($filters, $request->user()->can('visitors.manage')),
            'filters' => $filters->toArray(),
            'options' => [
                'statuses' => collect(GuardianStatus::cases())
                    ->map(fn (GuardianStatus $status) => ['value' => $status->value, 'label' => $status->label()])
                    ->all(),
                'sorts' => collect(GuardianSort::cases())
                    ->map(fn (GuardianSort $sort) => ['value' => $sort->value, 'label' => $sort->label()])
                    ->all(),
            ],
        ]);
    }

    public function store(StoreGuardianRequest $request, GuardianManager $manager): RedirectResponse
    {
        $manager->create($request->user(), $request->payload());

        return back();
    }

    public function update(UpdateGuardianRequest $request, Guardian $guardian, GuardianManager $manager): RedirectResponse
    {
        $manager->update($request->user(), $guardian, $request->payload());

        return back();
    }

    public function deactivate(Request $request, Guardian $guardian, GuardianManager $manager): RedirectResponse
    {
        $manager->deactivate($request->user(), $guardian);

        return back();
    }

    public function reactivate(
        Request $request,
        Guardian $guardian,
        GuardianManager $manager,
        GuardianNameCheck $names,
    ): RedirectResponse {
        $conflict = $names->conflict($guardian->first_name, $guardian->last_name, $guardian->getKey());

        if ($conflict) {
            throw ValidationException::withMessages([
                'guardian' => "Another active guardian has a very similar name: {$conflict->displayName()}. The gate could not tell them apart.",
            ]);
        }

        $manager->reactivate($request->user(), $guardian);

        return back();
    }
}
