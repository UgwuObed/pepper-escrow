<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Public documentation. No login, so a partner can hand the link to their
 * own developers and users. Lives with the code so it ships with it.
 */
class DocsController extends Controller
{
    /** slug => [title, one-line summary], in reading order. */
    public const PAGES = [
        'index' => ['Overview', 'What Peppa does and how to get started'],
        'conditional-settlements' => ['Conditional settlements', 'Participants, release rules and holds'],
        'vibans' => ['Traceable incoming payments (vIBANs)', 'Each payment paid into its own UK account or IBAN'],
        'dashboard' => ['Using the dashboard', 'Everything without writing code'],
        'p2p-nigeria' => ['P2P conditional payments (Nigeria)', 'Naira payments between a buyer and a seller, by card or bank transfer'],
        'webhooks' => ['Notifications', 'Being told when things happen'],
        'reference' => ['API reference', 'Every endpoint and its fields'],
    ];

    /** Earlier page names, so links already shared keep working. */
    public const RENAMED = [
        'conditional-payments' => 'conditional-settlements',
        'bank-transfers' => 'vibans',
        'escrow-api' => 'p2p-nigeria',
    ];

    public function show(string $page = 'index'): View|RedirectResponse
    {
        if (isset(self::RENAMED[$page])) {
            return redirect()->route('docs', ['page' => self::RENAMED[$page]], 301);
        }

        abort_unless(array_key_exists($page, self::PAGES), 404);

        $slugs = array_keys(self::PAGES);
        $i = array_search($page, $slugs, true);

        return view("docs.{$page}", [
            'page' => $page,
            'pages' => self::PAGES,
            'title' => self::PAGES[$page][0],
            'base' => rtrim(url('/'), '/'),
            'prev' => $slugs[$i - 1] ?? null,
            'next' => $slugs[$i + 1] ?? null,
        ]);
    }
}
