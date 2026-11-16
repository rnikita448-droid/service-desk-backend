<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TicketController extends Controller
{
    // Список заявок (в зависимости от роли)
    public function index()
    {
        $user = Auth::user();
        
        if ($user->role->name === 'admin') {
            $tickets = Ticket::with(['user', 'category', 'executor'])->latest()->paginate(10);
        } elseif ($user->role->name === 'executor') {
            $tickets = Ticket::where('executor_id', $user->id)
                ->orWhere('status', 'new')
                ->with(['user', 'category'])->latest()->paginate(10);
        } else {
            $tickets = Ticket::where('user_id', $user->id)
                ->with(['category'])->latest()->paginate(10);
        }
        
        return response()->json($tickets);
    }

    // Создание заявки
    public function store(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'category_id' => 'required|exists:categories,id',
            'priority' => 'in:low,medium,high',
        ]);

        $ticket = Ticket::create([
            'user_id' => Auth::id(),
            'title' => $request->title,
            'description' => $request->description,
            'category_id' => $request->category_id,
            'priority' => $request->priority ?? 'medium',
            'status' => 'new',
        ]);

        return response()->json($ticket, 201);
    }

    // Просмотр одной заявки
    public function show($id)
    {
        $user = Auth::user();
        $ticket = Ticket::with(['user', 'category', 'executor', 'comments.user', 'attachments'])->findOrFail($id);

        if ($user->role->name === 'applicant' && $ticket->user_id !== $user->id) {
            return response()->json(['message' => 'Нет доступа'], 403);
        }

        return response()->json($ticket);
    }

    // Смена статуса
    public function changeStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:in_progress,resolved,closed,rejected',
        ]);

        $ticket = Ticket::findOrFail($id);
        $user = Auth::user();

        if ($request->status === 'in_progress' && $user->role->name === 'executor') {
            $ticket->executor_id = $user->id;
            $ticket->status = 'in_progress';
        } elseif (in_array($request->status, ['resolved', 'rejected']) && ($user->role->name === 'executor' || $user->role->name === 'admin')) {
            $ticket->status = $request->status;
        } elseif ($request->status === 'closed' && $ticket->user_id === $user->id) {
            $ticket->status = 'closed';
        } else {
            return response()->json(['message' => 'Действие недопустимо'], 403);
        }

        $ticket->save();
        return response()->json($ticket);
    }
}