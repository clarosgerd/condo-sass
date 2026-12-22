<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Access\Listings\ResidentVisits;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Q2 (ACC-12): todos los ingresos que ve el residente. Los últimos también salen en "Mis visitas".
 */
final class ResidentVisitController extends Controller
{
    private const int PER_PAGE = 25;

    public function index(Request $request, ResidentVisits $visits): Response
    {
        $page = $visits->query((int) $request->user()?->id)->simplePaginate(self::PER_PAGE);

        return Inertia::render('condominium/access/invitations/entries', [
            'visits' => $visits->rows($page->items()),
            'page' => $page->currentPage(),
            'prev_page_url' => $page->previousPageUrl(),
            'next_page_url' => $page->nextPageUrl(),
        ]);
    }
}
