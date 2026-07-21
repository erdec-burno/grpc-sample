<?php

namespace Tests\Feature;

use App\Services\UserGrpcService;
use Tests\TestCase;

class UserRoutesTest extends TestCase
{
    public function test_get_user_returns_user_payload(): void
    {
        $service = $this->createMock(UserGrpcService::class);
        $service->expects($this->once())
            ->method('getUser')
            ->with(7)
            ->willReturn([
                'ok' => true,
                'data' => [
                    'id' => 7,
                    'name' => 'Alice',
                    'email' => 'alice@example.com',
                    'status' => 1,
                ],
            ]);

        $this->app->instance(UserGrpcService::class, $service);

        $this->getJson('/users/7')
            ->assertOk()
            ->assertJson([
                'id' => 7,
                'name' => 'Alice',
                'email' => 'alice@example.com',
                'status' => 1,
            ]);
    }

    public function test_get_user_returns_not_found_when_grpc_service_reports_missing_user(): void
    {
        $service = $this->createMock(UserGrpcService::class);
        $service->expects($this->once())
            ->method('getUser')
            ->with(404)
            ->willReturn([
                'ok' => false,
                'error' => 'User not found',
                'code' => \Grpc\STATUS_NOT_FOUND,
            ]);

        $this->app->instance(UserGrpcService::class, $service);

        $this->getJson('/users/404')
            ->assertNotFound()
            ->assertJson([
                'error' => 'User not found',
            ]);
    }

    public function test_post_users_returns_created_user_payload(): void
    {
        $service = $this->createMock(UserGrpcService::class);
        $service->expects($this->once())
            ->method('createUser')
            ->with('Alice', 'alice@example.com')
            ->willReturn([
                'ok' => true,
                'data' => [
                    'id' => 11,
                    'name' => 'Alice',
                    'email' => 'alice@example.com',
                    'status' => 1,
                ],
            ]);

        $this->app->instance(UserGrpcService::class, $service);

        $this->postJson('/users', [
            'name' => 'Alice',
            'email' => 'alice@example.com',
        ])
            ->assertCreated()
            ->assertJson([
                'id' => 11,
                'name' => 'Alice',
                'email' => 'alice@example.com',
                'status' => 1,
            ]);
    }

    public function test_post_users_returns_conflict_for_duplicate_email(): void
    {
        $service = $this->createMock(UserGrpcService::class);
        $service->expects($this->once())
            ->method('createUser')
            ->with('Alice', 'alice@example.com')
            ->willReturn([
                'ok' => false,
                'error' => 'User with this email already exists',
                'code' => \Grpc\STATUS_ALREADY_EXISTS,
            ]);

        $this->app->instance(UserGrpcService::class, $service);

        $this->postJson('/users', [
            'name' => 'Alice',
            'email' => 'alice@example.com',
        ])
            ->assertStatus(409)
            ->assertJson([
                'error' => 'User with this email already exists',
            ]);
    }
}
