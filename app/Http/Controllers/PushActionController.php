<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\User;
use App\Support\PushActions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Buttons of the reminder notifications, called by public/push-sw.js. Authenticated by the signature of the
 * URL (PushActions::url), which fixes user, task and occurrence.
 */
class PushActionController extends Controller
{
    public function store(Request $request, string $action, string $user, string $task): JsonResponse
    {
        $occurrence = $request->query('occurrence');
        abort_unless($occurrence === null || (is_string($occurrence) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $occurrence)), 404);

        $user = User::find($user);
        $task = Task::withTrashed()->find($task);
        abort_if($user === null || $task === null, 404);

        [$status, $result] = PushActions::perform($user, $task, $action, $occurrence);

        return response()->json(['result' => $result], $status);
    }
}
