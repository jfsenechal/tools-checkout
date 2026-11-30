<?php

declare(strict_types=1);

use App\Enums\StatusToolEnum;
use App\Models\Category;
use App\Models\Checkout;
use App\Models\Tag;
use App\Models\Tool;
use App\Models\Worker;

it('returns active checkouts for a worker', function () {
    $worker = Worker::create([
        'first_name' => 'John',
        'last_name' => 'Doe',
        'email' => 'john@example.com',
        'status' => 'active',
    ]);

    $category = Category::factory()->create(['name' => 'Power Tools']);

    $tool = Tool::create([
        'name' => 'Test Drill',
        'category_id' => $category->id,
        'status' => StatusToolEnum::CheckedOut,
    ]);

    Checkout::create([
        'tool_id' => $tool->id,
        'worker_id' => $worker->id,
        'checked_out_at' => now(),
    ]);

    $response = $this->getJson("/api/scanner/workers/{$worker->id}/tools");

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.worker.id', $worker->id)
        ->assertJsonCount(1, 'data.checkouts')
        ->assertJsonPath('data.checkouts.0.tool.name', 'Test Drill');
});

it('excludes returned checkouts', function () {
    $worker = Worker::create([
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'email' => 'jane@example.com',
        'status' => 'active',
    ]);

    $category = Category::factory()->create(['name' => 'Power Tools']);

    $tool = Tool::create([
        'name' => 'Returned Drill',
        'category_id' => $category->id,
        'status' => StatusToolEnum::Available,
    ]);

    Checkout::create([
        'tool_id' => $tool->id,
        'worker_id' => $worker->id,
        'checked_out_at' => now()->subDay(),
        'returned_at' => now(),
    ]);

    $response = $this->getJson("/api/scanner/workers/{$worker->id}/tools");

    $response->assertOk()
        ->assertJsonCount(0, 'data.checkouts');
});

it('scans a worker QR code and returns worker with checkouts', function () {
    $worker = Worker::create([
        'first_name' => 'Alice',
        'last_name' => 'Smith',
        'email' => 'alice@example.com',
        'status' => 'active',
    ]);

    $category = Category::factory()->create(['name' => 'Hand Tools']);

    $tool = Tool::create([
        'name' => 'Hammer',
        'category_id' => $category->id,
        'status' => StatusToolEnum::CheckedOut,
    ]);

    Checkout::create([
        'tool_id' => $tool->id,
        'worker_id' => $worker->id,
        'checked_out_at' => now(),
    ]);

    $qrData = 'GSTOCK:W:'.$worker->id;

    $response = $this->postJson('/api/scanner/scan-worker', ['qr_data' => $qrData]);

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.worker.id', $worker->id)
        ->assertJsonPath('data.worker.first_name', 'Alice')
        ->assertJsonCount(1, 'data.checkouts')
        ->assertJsonPath('data.checkouts.0.tool.name', 'Hammer');
});

it('rejects non-worker QR code in scan-worker endpoint', function () {
    $qrData = 'GSTOCK:T:1';

    $response = $this->postJson('/api/scanner/scan-worker', ['qr_data' => $qrData]);

    $response->assertStatus(400)
        ->assertJsonPath('success', false);
});

it('returns 404 for inactive worker QR scan', function () {
    $worker = Worker::create([
        'first_name' => 'Bob',
        'last_name' => 'Inactive',
        'email' => 'bob@example.com',
        'status' => 'inactive',
    ]);

    $qrData = 'GSTOCK:W:'.$worker->id;

    $response = $this->postJson('/api/scanner/scan-worker', ['qr_data' => $qrData]);

    $response->assertStatus(404)
        ->assertJsonPath('success', false);
});

it('includes the tag in the workers listing', function () {
    $tag = Tag::create(['name' => 'Maintenance']);

    Worker::create([
        'first_name' => 'Alice',
        'last_name' => 'Smith',
        'email' => 'alice@example.com',
        'status' => 'active',
        'tag_id' => $tag->id,
    ]);

    $response = $this->getJson('/api/scanner/workers');

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.0.tag.id', $tag->id)
        ->assertJsonPath('data.0.tag.name', 'Maintenance');
});

it('returns a null tag for workers without one', function () {
    Worker::create([
        'first_name' => 'Carol',
        'last_name' => 'Jones',
        'email' => 'carol@example.com',
        'status' => 'active',
    ]);

    $response = $this->getJson('/api/scanner/workers');

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.0.tag', null);
});
