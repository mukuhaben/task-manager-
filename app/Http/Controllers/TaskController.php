<?php

namespace App\Http\Controllers;

use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

class TaskController extends Controller
{
    // ─────────────────────────────────────────────────────────────────────────
    // 1. LIST TASKS
    // GET /api/tasks
    // ─────────────────────────────────────────────────────────────────────────
    public function index(): JsonResponse
    {
        $tasks = Task::orderByRaw(
                "FIELD(priority, '" . implode("','", Task::$prioritySortOrder) . "')"
            )
            ->orderBy('due_date', 'asc')
            ->get();

        return response()->json($tasks);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 2. CREATE TASK
    // POST /api/tasks
    // ─────────────────────────────────────────────────────────────────────────
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => [
                'required',
                'string',
                'max:255',
                Rule::unique('tasks')->where(function ($query) use ($request) {
                    return $query->where('due_date', $request->due_date);
                }),
            ],
            'priority' => [
                'required',
                Rule::in([
                    Task::PRIORITY_LOW,
                    Task::PRIORITY_MEDIUM,
                    Task::PRIORITY_HIGH
                ]),
            ],
            'due_date' => [
                'required',
                'date',
                'date_format:Y-m-d',
                'after_or_equal:today',
            ],
        ]);

        $task = Task::create($validated);

        return response()->json($task, 201);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 3. UPDATE STATUS
    // PATCH /api/tasks/{task}/status
    // ─────────────────────────────────────────────────────────────────────────
    public function updateStatus(Request $request, Task $task): JsonResponse
    {
        $validated = $request->validate([
            'status' => [
                'required',
                Rule::in([
                    Task::STATUS_PENDING,
                    Task::STATUS_IN_PROGRESS,
                    Task::STATUS_DONE,
                ]),
            ],
        ]);

        if (!$task->canTransitionTo($validated['status'])) {
            return response()->json([
                'message' => 'Invalid status transition.',
                'current_status' => $task->status,
                'requested_status' => $validated['status'],
                'allowed_next' => Task::$validTransitions[$task->status] ?? null,
            ], 422);
        }

        $task->update(['status' => $validated['status']]);

        return response()->json($task);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 4. DELETE TASK
    // DELETE /api/tasks/{task}
    // ─────────────────────────────────────────────────────────────────────────
    public function destroy(Task $task): JsonResponse
    {
        if (!$task->canBeDeleted()) {
            return response()->json([
                'message' => 'Only tasks with status "done" can be deleted.',
                'current_status' => $task->status,
            ], 422);
        }

        $task->delete();

        return response()->json([
            'message' => 'Task deleted successfully.',
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 5. DAILY REPORT (FIXED VERSION)
    // GET /api/tasks/report?date=YYYY-MM-DD
    // ─────────────────────────────────────────────────────────────────────────
    public function report(Request $request): JsonResponse
    {
        $date = $request->query('date', now()->toDateString());

        $tasks = Task::whereDate('due_date', $date)->get();

        $summary = [];

        foreach (['high', 'medium', 'low'] as $priority) {
            foreach (['pending', 'in_progress', 'done'] as $status) {
                $summary[$priority][$status] = $tasks
                    ->where('priority', $priority)
                    ->where('status', $status)
                    ->count();
            }
        }

        return response()->json([
            'date' => $date,
            'summary' => $summary,
        ]);
    }
}