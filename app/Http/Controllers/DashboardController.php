<?php

namespace App\Http\Controllers;

use App\Models\Evento;
use App\Services\DashboardService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Página inicial: números dos inscritos do evento escolhido no filtro.
     */
    public function __invoke(Request $request, DashboardService $dashboardService): View
    {
        // Evento escolhido no filtro.
        $eventoId = $request->integer('evento');

        // Nenhum evento escolhido (acabou de abrir a página): usa o mais recente, o de data mais nova.
        // Se ainda não houver nenhum evento cadastrado, fica null.
        if (! $eventoId) {
            $eventoMaisRecente = Evento::orderByDesc('data_evento')->orderByDesc('id')->first();
            $eventoId = $eventoMaisRecente?->id;
        }

        return view('dashboard', [
            'totais' => $dashboardService->calcularTotais($eventoId),
            'eventos' => Evento::orderBy('titulo')->get(['id', 'titulo']),
            // Evento que aparece selecionado no filtro.
            'eventoEscolhidoId' => $eventoId,
        ]);
    }
}
