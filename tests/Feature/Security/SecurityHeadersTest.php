<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_pages_send_a_nonce_based_content_security_policy(): void
    {
        $response = $this->get('/login')->assertOk();

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertNotNull($csp);
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9]{40}'/", $csp);

        foreach (["default-src 'self'", "object-src 'none'", "base-uri 'self'", "form-action 'self'", "frame-ancestors 'none'"] as $directive) {
            $this->assertStringContainsString($directive, $csp);
        }

        // Inline scripts must never be allowed wholesale.
        preg_match('/script-src ([^;]*)/', $csp, $m);
        $this->assertStringNotContainsString("'unsafe-inline'", $m[1]);
    }

    public function test_each_response_gets_a_fresh_nonce_that_matches_its_script_tags(): void
    {
        $nonce = fn ($r) => preg_match("/'nonce-([^']+)'/", $r->headers->get('Content-Security-Policy'), $m) ? $m[1] : null;

        $first = $this->get('/login');
        $second = $this->get('/login');

        $this->assertNotSame($nonce($first), $nonce($second));

        // Every <script> the page emits (the Vite bundle) carries this response's nonce.
        preg_match_all('/<script\b[^>]*>/i', $first->getContent(), $tags);
        $this->assertNotEmpty($tags[0]);
        foreach ($tags[0] as $tag) {
            $this->assertStringContainsString('nonce="'.$nonce($first).'"', $tag);
        }
    }

    public function test_hardening_headers_are_present(): void
    {
        $response = $this->get('/login');

        $response->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->assertHeaderMissing('X-Powered-By')
            // HSTS is only sent by production over HTTPS (Phase 8).
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_authenticated_pages_are_not_cached(): void
    {
        $this->actingAs($this->makeUser('super-admin'))
            ->get('/dashboard')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_print_pages_render_their_script_with_the_nonce(): void
    {
        $this->actingAs($this->makeUser('super-admin'));
        $response = $this->get(route('reports.print', 'total-assets'))->assertOk();

        preg_match("/'nonce-([^']+)'/", $response->headers->get('Content-Security-Policy'), $m);
        $response->assertSee('<script nonce="'.$m[1].'">', false);
    }

    /**
     * Regression guard: the CSP blocks inline event handlers and un-nonced scripts,
     * so any added to a view would silently stop working in the browser.
     */
    public function test_views_contain_no_inline_handlers_or_unnonced_scripts(): void
    {
        $offenders = [];

        foreach (File::allFiles(resource_path('views')) as $file) {
            $source = $file->getContents();

            // on*="..." attributes (Alpine's @click / x-on:click are fine: they are not HTML handlers).
            if (preg_match_all('/<[^>]*\son[a-z]+\s*=\s*["\']/i', $source, $m)) {
                $offenders[] = $file->getRelativePathname().': '.trim($m[0][0]);
            }
            if (preg_match_all('/<script\b(?![^>]*\bnonce=)[^>]*>/i', $source, $m)) {
                $offenders[] = $file->getRelativePathname().': '.$m[0][0];
            }
            if (stripos($source, 'javascript:') !== false) {
                $offenders[] = $file->getRelativePathname().': javascript: URL';
            }
        }

        $this->assertSame([], $offenders, "Views must not use inline handlers or un-nonced scripts:\n".implode("\n", $offenders));
    }

    public function test_csp_can_be_switched_off_by_config(): void
    {
        config(['itams.security.csp' => false]);

        $this->get('/login')->assertHeaderMissing('Content-Security-Policy');
    }
}
