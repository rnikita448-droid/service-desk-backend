<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TicketController extends Controller
{
    // Список заявок (в зависимости от роли)
public function index(Request $request)
{
    $user = Auth::user();
    $query = Ticket::with(['user', 'category', 'executor']);

    // Фильтр по роли
    if ($user->role->name === 'executor') {
        $query->where('executor_id', $user->id)->orWhere('status', 'new');
    } elseif ($user->role->name !== 'admin') {
        $query->where('user_id', $user->id);
    }

    // Поиск по названию
    if ($request->has('search') && $request->search != '') {
        $query->where('title', 'ILIKE', '%' . $request->search . '%');
    }

    $tickets = $query->latest()->paginate(10);
    
    return response()->json($tickets);
}

    // Создание заявки
    public function store(Request $request)
    {
        $request->validate([
    'title' => 'required|string|min:3|max:255', // Минимум 3 символа
    'description' => 'required|string|min:5', // Минимум 5 символов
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
    public function destroy($id)
{
    $user = Auth::user();
    
    // Проверяем, что это админ
    if ($user->role->name !== 'admin') {
        return response()->json(['message' => 'Только администратор может удалять заявки'], 403);
    }

    $ticket = Ticket::findOrFail($id);
    $ticket->delete();

    return response()->json(['message' => 'Заявка удалена']);
}
public function stats()
{
    $user = Auth::user();
    
    // Если админ — считаем вообще всё
    if ($user->role->name === 'admin') {
        $total = Ticket::count();
        $inProgress = Ticket::where('status', 'in_progress')->count();
        $resolved = Ticket::whereIn('status', ['resolved', 'closed'])->count();
        $new = Ticket::where('status', 'new')->count();
    } else {
        // Заявитель и Исполнитель видят статистику по своим (доступным) заявкам
        $query = Ticket::where('user_id', $user->id)
            ->orWhere('executor_id', $user->id);
        
        $total = $query->count();
        $inProgress = (clone $query)->where('status', 'in_progress')->count();
        $resolved = (clone $query)->whereIn('status', ['resolved', 'closed'])->count();
        $new = (clone $query)->where('status', 'new')->count();
    }

    return response()->json([
        'total' => $total,
        'new' => $new,
        'in_progress' => $inProgress,
        'resolved' => $resolved,
    ]);
}
}