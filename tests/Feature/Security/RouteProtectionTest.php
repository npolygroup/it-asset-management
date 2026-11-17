<?php

namespace Tests\Feature\Security;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * Walks every registered route, so a route added later without the auth
 * middleware fails this test instead of quietly going public.
 */
class RouteProtectionTest extends TestCase
{
    /** The only routes a guest may reach. */
    private const PUBLIC_ROUTES = ['/', 'login', 'up'];

    public function test_every_route_except_the_public_ones_requires_authentication(): void
    {
        $checked = 0;

        foreach (Router::getRoutes() as $route) {
            /** @var Route $route */
            if (in_array($route->uri(), self::PUBLIC_ROUTES, true)) {
                continue;
            }

            $this->assertContains('auth', $route->gatherMiddleware(), "Route [{$route->uri()}] is missing the auth middleware.");

            $method = $route->methods()[0];
            $uri = '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri());

            $this->call($method, $uri)->assertRedirect(route('login'));
            $checked++;
        }

        $this->assertGreaterThan(80, $checked, 'Expected to check every application route.');
    }

    public function test_authenticated_routes_also_require_a_changed_password(): void
    {
        $allowedBeforeChange = ['logout', 'password'];

        foreach (Router::getRoutes() as $route) {
            $middleware = $route->gatherMiddleware();
            if (! in_array('auth', $middleware, true) || in_array($route->uri(), $allowedBeforeChange, true)) {
                continue;
            }

            $this->assertContains('password.changed', $middleware, "Route [{$route->uri()}] skips the forced password change.");
        }
    }

    public function test_private_storage_is_not_served_directly(): void
    {
        $this->assertFalse(Router::has('storage.local'), 'The private disk must only be served through AttachmentController.');
        $this->get('/storage/attachments/device/2026/01/x.jpg')->assertNotFound();
    }

    public function test_state_changing_requests_require_a_csrf_token(): void
    {
        // CSRF checks are skipped while running tests unless the middleware sees a non-testing app.
        $this->app['env'] = 'production';
        config(['app.env' => 'production']);

        $this->post('/login', ['identifier' => 'superadmin', 'password' => 'x'])->assertStatus(419);
    }
}
