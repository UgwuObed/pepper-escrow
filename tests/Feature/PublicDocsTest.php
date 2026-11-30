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
