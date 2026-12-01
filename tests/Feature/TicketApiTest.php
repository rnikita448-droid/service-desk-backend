<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::insert([
            ['id' => 1, 'name' => 'admin'],
            ['id' => 2, 'name' => 'executor'],
            ['id' => 3, 'name' => 'applicant'],
        ]);

        Category::create(['name' => 'Тестовая категория']);
    }

    public function test_guest_cannot_create_ticket()
    {
        $response = $this->postJson('/api/tickets', [
            'title' => 'Test',
            'description' => 'Test',
            'category_id' => 1,
        ]);

        $response->assertStatus(401);
    }

     public function test_applicant_can_create_ticket()
    {
        $user = User::factory()->create(['role_id' => 3]);
        $category = Category::first(); // Берем реальную категорию из базы
        
        $response = $this->actingAs($user, 'api')->postJson('/api/tickets', [
            'title' => 'Не работает принтер',
            'description' => 'Очень срочно',
            'category_id' => $category->id, // Используем её ID
            'priority' => 'high',
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('tickets', ['title' => 'Не работает принтер', 'status' => 'new']);
    }

    public function test_applicant_can_see_only_own_tickets()
    {
        $applicant1 = User::factory()->create(['role_id' => 3]);
        $applicant2 = User::factory()->create(['role_id' => 3]);
        $category = Category::first();

        Ticket::create(['user_id' => $applicant1->id, 'title' => 'Заявка 1', 'description' => '...', 'category_id' => $category->id]);
        Ticket::create(['user_id' => $applicant2->id, 'title' => 'Заявка 2', 'description' => '...', 'category_id' => $category->id]);

        $response = $this->actingAs($applicant1, 'api')->getJson('/api/tickets');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonFragment(['title' => 'Заявка 1']);
        $response->assertJsonMissing(['title' => 'Заявка 2']);
    }

    public function test_admin_can_delete_ticket()
    {
        $admin = User::factory()->create(['role_id' => 1]);
        $category = Category::first();
        $ticket = Ticket::create([
            'user_id' => $admin->id, 
            'title' => 'На удаление', 
            'description' => '...', 
            'category_id' => $category->id
        ]);

        $response = $this->actingAs($admin, 'api')->deleteJson("/api/tickets/{$ticket->id}");

        $response->assertStatus(200);
        $this->assertDatabaseMissing('tickets', ['id' => $ticket->id]);
    }
        public function test_executor_can_take_ticket_in_progress()
    {
        $executor = User::factory()->create(['role_id' => 2]); // Исполнитель
        $applicant = User::factory()->create(['role_id' => 3]); // Заявитель
        $category = Category::first();
        
        $ticket = Ticket::create([
            'user_id' => $applicant->id,
            'title' => 'Заявка',
            'description' => '...',
            'category_id' => $category->id,
            'status' => 'new'
        ]);

        $response = $this->actingAs($executor, 'api')->patchJson("/api/tickets/{$ticket->id}/status", [
            'status' => 'in_progress'
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id,
            'status' => 'in_progress',
            'executor_id' => $executor->id
        ]);
    }

    public function test_applicant_cannot_take_ticket_in_progress()
    {
        $applicant = User::factory()->create(['role_id' => 3]);
        $category = Category::first();
        $ticket = Ticket::create([
            'user_id' => $applicant->id, 'title' => '...', 'description' => '...', 'category_id' => $category->id
        ]);

        $response = $this->actingAs($applicant, 'api')->patchJson("/api/tickets/{$ticket->id}/status", [
            'status' => 'in_progress'
        ]);

        $response->assertStatus(403); // Заявитель не может брать в работу
    }

    public function test_user_can_add_comment_to_ticket()
    {
        $user = User::factory()->create(['role_id' => 3]);
        $category = Category::first();
        $ticket = Ticket::create([
            'user_id' => $user->id, 'title' => '...', 'description' => '...', 'category_id' => $category->id
        ]);

        $response = $this->actingAs($user, 'api')->postJson("/api/tickets/{$ticket->id}/comments", [
            'text' => 'Тестовый комментарий'
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('comments', [
            'ticket_id' => $ticket->id,
            'user_id' => $user->id,
            'text' => 'Тестовый комментарий'
        ]);
    }

    public function test_user_can_upload_attachment_to_ticket()
    {
        \Illuminate\Support\Facades\Storage::fake('public'); // Эмулируем диск, чтобы не засорять реальную папку

        $user = User::factory()->create(['role_id' => 3]);
        $category = Category::first();
        $ticket = Ticket::create([
            'user_id' => $user->id, 'title' => '...', 'description' => '...', 'category_id' => $category->id
        ]);

        $file = \Illuminate\Http\UploadedFile::fake()->image('screenshot.jpg');

        $response = $this->actingAs($user, 'api')->postJson("/api/tickets/{$ticket->id}/attachments", [
            'file' => $file
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('attachments', [
            'ticket_id' => $ticket->id,
            'file_name' => 'screenshot.jpg'
        ]);
    }

    public function test_admin_can_create_category()
    {
        $admin = User::factory()->create(['role_id' => 1]);

        $response = $this->actingAs($admin, 'api')->postJson('/api/categories', [
            'name' => 'Новая категория'
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('categories', ['name' => 'Новая категория']);
    }
}