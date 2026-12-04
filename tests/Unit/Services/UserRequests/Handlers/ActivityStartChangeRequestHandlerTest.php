<?php

declare(strict_types=1);

namespace Tests\Unit\Services\UserRequests\Handlers;

use App\Enums\UserRequestType;
use App\Services\UserRequests\Handlers\ActivityStartChangeRequestHandler;
use App\Services\UserRequests\UserRequestHandlerRegistry;
use Tests\TestCase;

final class ActivityStartChangeRequestHandlerTest extends TestCase
{
    public function test_registry_resolves_activity_start_change_handler(): void
    {
        $registry = app(UserRequestHandlerRegistry::class);
        $handler = $registry->get(UserRequestType::ActivityStartChange);

        $this->assertInstanceOf(ActivityStartChangeRequestHandler::class, $handler);
        $this->assertSame(UserRequestType::ActivityStartChange, $handler->type());
    }
}
