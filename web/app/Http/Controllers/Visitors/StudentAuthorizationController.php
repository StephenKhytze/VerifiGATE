<?php

namespace App\Http\Controllers\Visitors;

use App\Http\Controllers\Controller;
use App\Http\Requests\Visitors\StoreAuthorizationRequest;
use App\Models\Guardian;
use App\Models\PickupAuthorization;
use App\Models\Student;
use App\Services\Accounts\ViewerPresenter;
use App\Services\Pickup\PickupAuthorizationManager;
use App\Services\Pickup\PickupRules;
use App\Services\Pickup\PickupRuleViolation;
use App\Services\Pickup\StudentAuthorizationList;
use App\Services\Pickup\StudentAuthorizationPanel;
use App\Services\Pickup\StudentPickupFilters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StudentAuthorizationController extends Controller
{
    public function index(Request $request, StudentAuthorizationList $students, ViewerPresenter $viewer): Response
    {
        $filters = StudentPickupFilters::fromRequest($request);

        return Inertia::render('visitors/students/index', [
            'viewer' => $viewer->for($request->user()),
            'students' => $students->paginate($filters),
            'filters' => $filters->toArray(),
            'options' => ['levels' => $students->levelOptions()],
        ]);
    }

    public function show(
        Request $request,
        Student $student,
        StudentAuthorizationPanel $panel,
        ViewerPresenter $viewer,
    ): Response {
        $this->assertCollectible($student);

        return Inertia::render('visitors/students/show', [
            'viewer' => $viewer->for($request->user()),
        ] + $panel->for($student));
    }

    public function guardians(Request $request, Student $student, StudentAuthorizationPanel $panel): JsonResponse
    {
        $this->assertCollectible($student);

        $search = $request->query('search');

        return response()->json([
            'data' => $panel->guardianOptions($student, is_string($search) ? $search : null),
        ]);
    }

    public function store(
        StoreAuthorizationRequest $request,
        Student $student,
        PickupAuthorizationManager $manager,
    ): RedirectResponse {
        $guardian = Guardian::findOrFail($request->integer('guardian_id'));

        try {
            $manager->add($request->user(), $guardian, $student, $request->validated('relationship'));
        } catch (PickupRuleViolation $violation) {
            throw ValidationException::withMessages(['authorization' => $violation->getMessage()]);
        }

        return back();
    }

    public function remove(
        Request $request,
        PickupAuthorization $authorization,
        PickupAuthorizationManager $manager,
    ): RedirectResponse {
        try {
            $manager->remove($request->user(), $authorization);
        } catch (PickupRuleViolation $violation) {
            throw ValidationException::withMessages(['authorization' => $violation->getMessage()]);
        }

        return back();
    }

    /** Only students who could be collected today have a panel. */
    private function assertCollectible(Student $student): void
    {
        abort_unless(
            app(PickupRules::class)->collectibleStudents()->whereKey($student->getKey())->exists(),
            404,
        );
    }
}
