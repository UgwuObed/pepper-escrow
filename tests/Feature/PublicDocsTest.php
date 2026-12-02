<?php

namespace Tests\Feature;

use App\Http\Controllers\DocsController;
use Tests\TestCase;

/** The public documentation is reachable without signing in, page by page. */
class PublicDocsTest extends TestCase
{
    public function test_every_page_renders_without_a_login(): void
    {
        foreach (array_keys(DocsController::PAGES) as $page) {
            $url = $page === 'index' ? '/docs' : "/docs/{$page}";

            $this->get($url)
                ->assertOk()
                ->assertSee(DocsController::PAGES[$page][0])
                ->assertSee(rtrim(url('/'), '/'), false);
        }
    }

    public function test_old_page_names_redirect_to_the_new_ones(): void
    {
        $this->get('/docs/conditional-payments')->assertRedirect(route('docs', ['page' => 'conditional-settlements']));
        $this->get('/docs/bank-transfers')->assertRedirect(route('docs', ['page' => 'vibans']));
        $this->get('/docs/escrow-api')->assertRedirect(route('docs', ['page' => 'p2p-nigeria']));
    }

    public function test_the_wording_the_client_asked_for_is_used(): void
    {
        $this->get('/docs')
            ->assertSee('Conditional settlements')
            ->assertSee('Traceable incoming payments (vIBANs)')
            ->assertSee('P2P conditional payments (Nigeria)')
            ->assertDontSee('Escrow transactions');

        $this->get('/docs')->assertSee('Peppa never holds your money and never moves it');

        $this->get('/docs/vibans')->assertDontSee("Peppa's name", false);
        $this->get('/merchant/register')->assertSee('Join Peppa today');
    }

    public function test_links_are_https_behind_cloudflare(): void
    {
        // Cloudflare terminates TLS and forwards plain HTTP with this header.
        $this->withHeaders(['X-Forwarded-Proto' => 'https'])
            ->get('http://oloja.test/docs')
            ->assertSee('https://oloja.test/merchant/register', false)
            ->assertDontSee('http://oloja.test/merchant/register', false);
    }

    public function test_an_unknown_page_is_not_found(): void
    {
        $this->get('/docs/nope')->assertNotFound();
    }

    public function test_the_reference_lists_the_bank_transfer_endpoints(): void
    {
        $this->get('/docs/reference')
            ->assertSee('/api/holds/{reference}/milestones', false)
            ->assertSee('/api/client/bank-transfer/assign', false)
            ->assertSee('bank_transfer', false);
    }
}
