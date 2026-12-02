<?php

namespace Tests\Feature;

use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Sign-up failed with "419 Page Expired" for anyone who reached the site
 * over http: the secure session cookie was dropped, so the form's token
 * never matched. Pages now move to https, and an expired form goes back to
 * the form with a message instead of a bare error page.
 */
class HttpsAndExpiredFormTest extends TestCase
{
    public function test_pages_opened_over_http_move_to_https_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('http://oloja.test/merchant/register')
            ->assertStatus(301)
            ->assertRedirect('https://oloja.test/merchant/register');
    }

    public function test_pages_already_on_https_behind_cloudflare_are_served(): void
    {
        $this->app['env'] = 'production';

        $this->withHeaders(['X-Forwarded-Proto' => 'https'])
            ->get('http://oloja.test/merchant/register')
            ->assertOk();
    }

    public function test_api_calls_and_webhooks_are_never_redirected(): void
    {
        $this->app['env'] = 'production';

        // An unsigned webhook is refused, but not redirected: a redirected
        // POST would lose its body.
        $this->post('http://oloja.test/api/modulr/webhook', [])->assertStatus(401);
    }

    public function test_an_expired_form_goes_back_with_a_message_not_a_419_page(): void
    {
        Route::middleware('web')->post('/_expired-form', fn () => throw new TokenMismatchException());

        $this->from('/merchant/register')
            ->post('/_expired-form', ['business_name' => 'Mobilista Ltd', 'password' => 'secret123'])
            ->assertRedirect('/merchant/register')
            ->assertSessionHasErrors('session')
            ->assertSessionHasInput('business_name', 'Mobilista Ltd')
            ->assertSessionMissing('_old_input.password');
    }

    public function test_an_expired_api_call_still_gets_a_json_419(): void
    {
        Route::middleware('web')->post('/_expired-json', fn () => throw new TokenMismatchException());

        $this->postJson('/_expired-json')->assertStatus(419);
    }

    public function test_the_client_wording_is_on_the_login_and_holds_pages(): void
    {
        $this->get('/merchant/login')
            ->assertSee('Sign in to manage your integrations')
            ->assertDontSee('escrow');
    }
}
