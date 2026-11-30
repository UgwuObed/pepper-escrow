<?php

namespace App\Http\Controllers;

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
        'conditional-payments' => ['Conditional payments', 'Participants, release rules and holds'],
        'bank-transfers' => ['Bank transfers (IBAN)', 'Holds paid into their own UK account or IBAN'],
        'dashboard' => ['Using the dashboard', 'Everything without writing code'],
        'escrow-api' => ['Escrow transactions (Nigeria)', 'Naira escrow by card or bank transfer'],
        'webhooks' => ['Notifications', 'Being told when things happen'],
        'reference' => ['API reference', 'Every endpoint and its fields'],
    ];

    public function show(string $page = 'index'): View
    {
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
