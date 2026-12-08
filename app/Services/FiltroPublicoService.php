<?php

namespace App\Services;

use App\Enums\FiltroPublico;
use App\Enums\StatusIngresso;
use App\Enums\StatusPresenca;
use App\Models\Inscrito;
use Illuminate\Database\Eloquent\Builder;

/**
 * Filtro do público (Pagantes, Não pagantes, Presentes, Ausentes ou Toda a base).
 * Usado pelas automações (AutomacaoEnvioService) e pelos disparos (DisparoEnvioService).
 */
class FiltroPublicoService
{
    /**
     * Restringe a consulta de inscritos ao público escolhido.
     * Só acrescenta as condições: a consulta é executada depois, por quem chamou (get(), exists()…).
     *
     * O status é lido na hora do envio: quem pagou antes dos 15 minutos não recebe o lembrete de "não pagantes".
     *
     * @param  Builder<Inscrito>  $query
     * @return Builder<Inscrito>
     */
    public function filtrarInscritos(Builder $query, FiltroPublico $filtro): Builder
    {
        if ($filtro === FiltroPublico::Pagantes) {
            return $query->where('status_ingresso', StatusIngresso::Pago);
        }

        if ($filtro === FiltroPublico::NaoPagantes) {
            return $query->where('status_ingresso', StatusIngresso::Pendente);
        }

        // Presença só é marcada no dia do evento: logo após a inscrição ninguém é presente nem ausente ainda.
        if ($filtro === FiltroPublico::Presentes) {
            return $query->where('status_presenca', StatusPresenca::Presente);
        }

        if ($filtro === FiltroPublico::Ausentes) {
            return $query->where('status_presenca', StatusPresenca::Ausente);
        }

        // "Toda a base" (sem filtro): todos os inscritos.
        // Atenção: um filtro novo criado no enum também cai aqui (envia para todos) até ganhar o seu if.
        return $query;
    }
}
