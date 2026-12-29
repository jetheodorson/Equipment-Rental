<?php

namespace Tests\Feature;

use App\Http\Controllers\AuthBridgeController;
use App\Http\Controllers\StaffLoanController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthBridgeRouteTest extends TestCase
{
    public function test_no_application_route_forwards_to_express(): void
    {
        foreach (Route::getRoutes() as $route) {
            $this->assertNotSame(AuthBridgeController::class, $route->getControllerClass(), $route->uri());
        }
    }

    public function test_equipment_history_is_owned_by_the_native_staff_controller(): void
    {
        $route = Route::getRoutes()->match(Request::create('/api/equipment/42/history'));
        $this->assertSame(StaffLoanController::class, $route->getControllerClass());
        $this->assertSame('equipmentHistory', $route->getActionMethod());
    }
}
