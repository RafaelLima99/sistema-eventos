<?php

namespace App\Services;

use App\Enums\StatusIngresso;
use App\Models\Inscrito;
use Illuminate\Database\Eloquent\Builder;

/**
 * Totais dos cards da dashboard: inscritos, pagantes e não pagantes.
 */
class DashboardService
{
    /**
     * Quantos dias o "+N nos últimos dias" dos cards considera.
     */
    private const DIAS_RECENTES = 7;

    /**
     * Totais do evento. $eventoId vem null só quando ainda não há eventos: aí tudo fica zero.
     *
     * @return array{
     *     inscritos: int,
     *     inscritos_recentes: int,
     *     pagantes: int,
     *     pagantes_recentes: int,
     *     nao_pagantes: int,
     *     nao_pagantes_recentes: int,
     *     dias_recentes: int,
     * }
     */
    public function calcularTotais(?int $eventoId): array
    {
        // Data de corte do "+N nos últimos 7 dias": de 7 dias atrás até agora.
        $inicioDoPeriodoRecente = now()->subDays(self::DIAS_RECENTES);

        return [
            'inscritos' => $this->inscritos($eventoId)->count(),
            // Inscrições feitas nos últimos 7 dias.
            'inscritos_recentes' => $this->inscritos($eventoId)->where('created_at', '>=', $inicioDoPeriodoRecente)->count(),

            'pagantes' => $this->inscritos($eventoId)->where('status_ingresso', StatusIngresso::Pago)->count(),
            // Pagamentos feitos nos últimos 7 dias (conta pela data do pagamento, não da inscrição).
            'pagantes_recentes' => $this->inscritos($eventoId)
                ->where('status_ingresso', StatusIngresso::Pago)
                ->where('pago_em', '>=', $inicioDoPeriodoRecente)
                ->count(),

            // Não pagantes: inscrição com pagamento pendente (mesma regra do filtro "Não pagantes").
            'nao_pagantes' => $this->inscritos($eventoId)->where('status_ingresso', StatusIngresso::Pendente)->count(),
            // Inscrições dos últimos 7 dias que ainda não foram pagas.
            'nao_pagantes_recentes' => $this->inscritos($eventoId)
                ->where('status_ingresso', StatusIngresso::Pendente)
                ->where('created_at', '>=', $inicioDoPeriodoRecente)
                ->count(),

            'dias_recentes' => self::DIAS_RECENTES,
        ];
    }

    /**
     * Consulta dos inscritos do evento.
     * Cada card parte de uma consulta nova, para um filtro não passar para o outro.
     *
     * @return Builder<Inscrito>
     */
    private function inscritos(?int $eventoId): Builder
    {
        return Inscrito::query()->where('evento_id', $eventoId);
    }
}
