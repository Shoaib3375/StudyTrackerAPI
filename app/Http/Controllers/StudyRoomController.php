<?php

namespace App\Http\Controllers;

use App\Models\StudyRoom;
use App\Models\RoomMember;
use App\Models\RoomTask;
use App\Models\RoomMessage;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Events\TaskStatusUpdated;
use App\Events\RoomMemberJoined;
use App\Events\RoomMessageSent;

class StudyRoomController extends ApiController // Changed to extend ApiController
{
    public function index()
    {
        $rooms = Auth::user()->roomMemberships()
            ->with(['room.owner', 'room.tasks', 'room.members.user'])
            ->get()
            ->pluck('room');

        return $this->successResponse($rooms, 'Study rooms retrieved successfully');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'member_emails' => 'nullable|array',
            'member_emails.*' => 'email'
        ]);

        $room = StudyRoom::create([
            'name' => $validated['name'],
            'description' => $validated['description'],
            'created_by' => Auth::id(),
            'is_active' => true
        ]);

        // Add creator as room owner
        RoomMember::create([
            'room_id' => $room->id,
            'user_id' => Auth::id(),
            'role' => 'owner',
            'joined_at' => now()
        ]);

        // Invite members if emails provided
        if (!empty($validated['member_emails'])) {
            foreach ($validated['member_emails'] as $email) {
                // Send invite emails here if needed// You can use Laravel's Mail facade to send invite emails
                \Mail::to($email)->send(new \App\Mail\RoomInviteMail($room, $email));
            }
        }

        return response()->json([
            'room' => $room,
            'invite_link' => $room->invite_link,
            'invite_code' => $room->invite_code,
            'message' => 'Room created successfully'
        ], 201);
    }

    public function show(StudyRoom $room)
    {
        $this->authorize('view', $room);

        $data = [
            'room' => $room->load(['owner', 'members.user']),
            'tasks' => $room->tasks()
                ->with(['completedByUser:id,name'])
                ->get()
                ->map(function ($task) use ($room) {
                    return [
                        'id' => $task->id,
                        'title' => $task->title,
                        'description' => $task->description,
                        'completed' => $task->completed,
                        'color' => $room->getTaskColor($task),
                        'completed_by' => $task->completedByUser?->name,
                        'completed_at' => $task->completed_at
                    ];
                }),
            'messages' => $room->messages()
                ->with('user:id,name')
                ->latest()
                ->take(50)
                ->get()
                ->reverse()
                ->values()
        ];

        return $this->successResponse($data, 'Room details retrieved successfully');
    }

    public function update(Request $request, StudyRoom $room)
    {
        $this->authorize('update', $room);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'is_active' => 'boolean'
        ]);

        $room->update($validated);

        return response()->json([
            'message' => 'Room updated successfully',
            'room' => $room->fresh()
        ]);
    }

    public function destroy(StudyRoom $room)
    {
        $this->authorize('delete', $room);
        $room->delete();
        return response()->json(['message' => 'Room deleted successfully']);
    }

    public function joinByCode(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|size:8'
        ]);

        $room = StudyRoom::where('invite_code', strtoupper($validated['code']))
            ->where('invite_link_expires_at', '>', now())
            ->firstOrFail();

        // Check if user is already a member
        if ($room->members()->where('user_id', Auth::id())->exists()) {
            return response()->json(['message' => 'Already a member'], 400);
        }

        $member = RoomMember::create([
            'room_id' => $room->id,
            'user_id' => Auth::id(),
            'role' => 'member',
            'joined_at' => now()
        ]);

        return response()->json([
            'message' => 'Successfully joined the room',
            'room' => $room->load(['owner', 'members.user'])
        ]);
    }

    public function refreshInviteCode(StudyRoom $room)
    {
        $this->authorize('update', $room);

        $room->refreshInviteCode();

        return response()->json([
            'invite_link' => $room->invite_link,
            'invite_code' => $room->invite_code,
            'expires_at' => $room->invite_link_expires_at
        ]);
    }

    public function addTask(Request $request, StudyRoom $room)
    {
        $this->authorize('update', $room);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'due_date' => 'nullable|date',
            'assigned_to' => 'nullable|exists:users,id',
            'color' => 'nullable|string|max:7' // Optional custom color
        ]);

        $task = $room->tasks()->create([
            ...$validated,
            'created_by' => Auth::id(),
            'color' => $validated['color'] ?? '#808080', // Default to gray
            'status' => 'pending'
        ]);

        return response()->json([
            'task' => $task->load(['assignedToUser:id,name,avatar']),
            'color' => $task->color,
            'hover_info' => [
                'created_by' => Auth::user()->name,
                'created_at' => $task->created_at->format('M j, Y H:i')
            ]
        ], 201);
    }

    public function updateTask(Request $request, StudyRoom $room, RoomTask $task)
    {
        $this->authorize('update', $room);

        if ($task->room_id !== $room->id) {
            return response()->json(['message' => 'Task does not belong to this room'], 400);
        }

        $validated = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'due_date' => 'nullable|date',
            'assigned_to' => 'nullable|exists:users,id'
        ]);

        $task->update($validated);

        return response()->json([
            'message' => 'Task updated successfully',
            'task' => $task->fresh()->load(['assignedToUser:id,name,avatar'])
        ]);
    }

    public function deleteTask(StudyRoom $room, RoomTask $task)
    {
        $this->authorize('update', $room);

        if ($task->room_id !== $room->id) {
            return response()->json(['message' => 'Task does not belong to this room'], 400);
        }

        $task->delete();
        return response()->json(['message' => 'Task deleted successfully']);
    }

    public function completeTask(Request $request, StudyRoom $room, RoomTask $task)
    {
        $this->authorize('update', $room);

        if ($task->room_id !== $room->id) {
            return $this->errorResponse('Task does not belong to this room', 400);
        }

        $task->update([
            'completed' => true,
            'completed_by' => Auth::id(),
            'completed_at' => now()
        ]);

        // Broadcast task update event
        broadcast(new TaskStatusUpdated($task, 'completed', [
            'id' => Auth::id(),
            'name' => Auth::user()->name
        ]))->toOthers();

        return $this->successResponse([
            'task' => $task->load(['completedByUser:id,name,avatar']),
            'hover_info' => [
                'completed_by' => Auth::user()->name,
                'completed_at' => $task->completed_at->format('M j, Y H:i'),
                'time_taken' => $task->created_at->diffForHumans($task->completed_at, true)
            ]
        ], 'Task marked as complete');
    }

    public function getTasks(StudyRoom $room)
    {
        $this->authorize('view', $room);

        $tasks = $room->tasks()
            ->with(['completedByUser:id,name,avatar', 'assignedToUser:id,name,avatar'])
            ->get()
            ->map(function ($task) {
                return [
                    'id' => $task->id,
                    'title' => $task->title,
                    'description' => $task->description,
                    'completed' => $task->completed,
                    'color' => $task->completed ?
                        '#' . substr(md5($task->completed_by), 0, 6) :
                        '#808080',
                    'hover_info' => $task->completed ? [
                        'completed_by' => $task->completedByUser->name,
                        'completed_at' => $task->completed_at->format('M j, Y H:i'),
                        'time_taken' => $task->created_at->diffForHumans($task->completed_at, true)
                    ] : [
                        'status' => 'Pending',
                        'assigned_to' => $task->assignedToUser?->name ?? 'Unassigned'
                    ]
                };
            });

        return response()->json([
            'tasks' => $tasks,
            'stats' => [
                'total' => $tasks->count(),
                'completed' => $tasks->where('completed', true)->count(),
                'pending' => $tasks->where('completed', false)->count()
            ]
        ]);
    }

    public function getTaskStats(StudyRoom $room)
    {
        $this->authorize('view', $room);

        $tasks = $room->tasks;
        $completedTasks = $tasks->where('completed', true);

        return response()->json([
            'total_tasks' => $tasks->count(),
            'completed_tasks' => $completedTasks->count(),
            'completion_rate' => $tasks->count() > 0
                ? round(($completedTasks->count() / $tasks->count()) * 100, 2)
                : 0,
            'by_member' => $room->members()
                ->with('user:id,name')
                ->get()
                ->map(function ($member) use ($room) {
                    $memberTasks = $room->tasks->where('assigned_to', $member->user_id);
                    $completed = $memberTasks->where('completed', true)->count();
                    return [
                        'member_name' => $member->user->name,
                        'assigned_tasks' => $memberTasks->count(),
                        'completed_tasks' => $completed,
                        'completion_rate' => $memberTasks->count() > 0
                            ? round(($completed / $memberTasks->count()) * 100, 2)
                            : 0
                    ];
                })
        ]);
    }

    public function sendMessage(Request $request, StudyRoom $room)
    {
        $this->authorize('view', $room);

        $validated = $request->validate([
            'message' => 'required|string|max:1000'
        ]);

        $message = $room->messages()->create([
            'user_id' => Auth::id(),
            'message' => $validated['message']
        ]);

        // Broadcast the message to all room members
        broadcast(new RoomMessageSent($message))->toOthers();

        return $this->successResponse(
            $message->load('user:id,name,avatar'),
            'Message sent successfully'
        );
    }

    public function getMessages(StudyRoom $room, Request $request)
    {
        $this->authorize('view', $room);

        $messages = $room->messages()
            ->with('user:id,name,avatar')
            ->when($request->since_id, function($query, $sinceId) {
                $query->where('id', '>', $sinceId);
            })
            ->latest()
            ->take(50)
            ->get()
            ->reverse()
            ->values();

        return $this->successResponse([
            'messages' => $messages,
            'has_more' => $room->messages()->count() > count($messages)
        ], 'Messages retrieved successfully');
    }

    public function kickMember(StudyRoom $room, User $user)
    {
        $this->authorize('manageMembers', $room);

        if ($room->created_by === $user->id) {
            return response()->json(['message' => 'Cannot remove room owner'], 403);
        }

        $room->members()->where('user_id', $user->id)->delete();
        return response()->json(['message' => 'Member removed successfully']);
    }

    public function updateMemberRole(Request $request, StudyRoom $room, User $user)
    {
        $this->authorize('manageMembers', $room);

        $validated = $request->validate([
            'role' => 'required|in:member,admin'
        ]);

        if ($room->created_by === $user->id) {
            return response()->json(['message' => 'Cannot change owner\'s role'], 403);
        }

        $room->members()
            ->where('user_id', $user->id)
            ->update(['role' => $validated['role']]);

        return response()->json(['message' => 'Member role updated successfully']);
    }

    public function getMembers(StudyRoom $room)
    {
        $this->authorize('view', $room);

        $members = $room->members()
            ->with('user:id,name,email,avatar')
            ->get()
            ->map(function ($member) use ($room) {
                return [
                    'id' => $member->user_id,
                    'name' => $member->user->name,
                    'email' => $member->user->email,
                    'avatar' => $member->user->avatar,
                    'role' => $member->role,
                    'joined_at' => $member->joined_at->format('Y-m-d H:i:s'),
                    'is_owner' => $room->created_by === $member->user_id,
                    'contribution' => [
                        'completed_tasks' => $room->tasks()
                            ->where('completed_by', $member->user_id)
                            ->count(),
                        'assigned_tasks' => $room->tasks()
                            ->where('assigned_to', $member->user_id)
                            ->count()
                    ]
                ];
            });

        return response()->json([
            'members' => $members,
            'stats' => [
                'total_members' => $members->count(),
                'admins' => $members->where('role', 'admin')->count(),
                'regular_members' => $members->where('role', 'member')->count()
            ]
        ]);
    }

    public function leaveRoom(StudyRoom $room)
    {
        if ($room->created_by === Auth::id()) {
            return response()->json(['message' => 'Room owner cannot leave the room'], 403);
        }

        $room->members()->where('user_id', Auth::id())->delete();
        return response()->json(['message' => 'Successfully left the room']);
    }

    public function getRoomActivity(StudyRoom $room)
    {
        $this->authorize('view', $room);

        $activity = collect();

        // Add task completions
        $taskCompletions = $room->tasks()
            ->where('completed', true)
            ->with(['completedByUser:id,name'])
            ->get()
            ->map(function ($task) {
                return [
                    'type' => 'task_completed',
                    'task_title' => $task->title,
                    'completed_by' => $task->completedByUser->name,
                    'timestamp' => $task->completed_at,
                ];
            });

        // Add member joins
        $memberJoins = $room->members()
            ->with('user:id,name')
            ->get()
            ->map(function ($member) {
                return [
                    'type' => 'member_joined',
                    'member_name' => $member->user->name,
                    'timestamp' => $member->joined_at,
                ];
            });

        $activity = $activity->concat($taskCompletions)
            ->concat($memberJoins)
            ->sortByDesc('timestamp')
            ->values();

        return response()->json([
            'activities' => $activity,
            'room_stats' => [
                'created_at' => $room->created_at->format('Y-m-d H:i:s'),
                'total_members' => $room->members()->count(),
                'total_tasks' => $room->tasks()->count(),
                'completion_rate' => $room->tasks()->count() > 0
                    ? round(($room->tasks()->where('completed', true)->count() / $room->tasks()->count()) * 100, 2)
                    : 0
            ]
        ]);
    }

    public function addMember(Request $request, StudyRoom $room)
    {
        $this->authorize('update', $room);

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id'
        ]);

        $user = User::findOrFail($validated['user_id']);

        // Add member to room
        $member = RoomMember::create([
            'room_id' => $room->id,
            'user_id' => $user->id,
            'role' => 'member',
            'joined_at' => now()
        ]);

        // Broadcast member joined event
        broadcast(new RoomMemberJoined($room, $user))->toOthers();

        return $this->successResponse([
            'member' => $member->load('user:id,name,email,avatar'),
            'room' => $room->fresh(['members.user'])
        ], 'Member added successfully');
    }
}
