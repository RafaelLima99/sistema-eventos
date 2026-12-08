<?php

namespace App\Services;

use App\Enums\StatusDisparo;
use App\Jobs\EnviarWhatsapp;
use App\Models\Disparo;
use App\Models\Inscrito;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Envia os disparos: uma mensagem de WhatsApp para os inscritos dos eventos marcados no disparo.
 *
 * Chamado pelo agendador a cada minuto (routes/console.php). Envia os disparos "Agendado" cujo horário
 * já chegou (ou sem horário, que são enviados na rodada seguinte) e depois os marca como "Concluído".
 */
class DisparoEnvioService
{
    public function __construct(private FiltroPublicoService $filtroPublicoService) {}

    public function enviarDisparosAgendadosSeHouver(): void
    {
        $disparos = Disparo::with(['whatsappMensagem', 'eventos'])
            ->where('status', StatusDisparo::Agendado)
            // Sem data e hora: envio imediato. Com data e hora: só quando o horário chegar.
            ->where(fn ($query) => $query->whereNull('agendado_para')->orWhere('agendado_para', '<=', now()))
            ->get();

        foreach ($disparos as $disparo) {
            // Marca como concluído e coloca as mensagens na fila juntos: se der erro no meio, nada é salvo
            // e o disparo continua "Agendado" para a próxima rodada (as mensagens ficam na tabela jobs, no mesmo banco).
            DB::transaction(function () use ($disparo) {
                $disparo->update(['status' => StatusDisparo::Concluido]);

                foreach ($this->buscarInscritosQueDevemReceber($disparo) as $inscrito) {
                    EnviarWhatsapp::dispatch($disparo->whatsappMensagem, $inscrito);
                }
            });
        }
    }

    /**
     * Uma inscrição por contato, nos eventos do disparo e no público escolhido.
     *
     * Quem está inscrito em mais de um dos eventos recebe uma vez só: as variáveis de evento
     * (nome, data, local…) usam a inscrição mais recente dele.
     *
     * @return Collection<int, Inscrito>
     */
    private function buscarInscritosQueDevemReceber(Disparo $disparo): Collection
    {
        $query = Inscrito::with(['contato', 'evento'])
            ->whereIn('evento_id', $disparo->eventos->pluck('id'))
            // A mais recente primeiro: o unique() abaixo fica com a primeira de cada contato.
            ->orderByDesc('id');

        // Só o público escolhido no disparo (Pagantes, Não pagantes…).
        $inscritos = $this->filtroPublicoService->filtrarInscritos($query, $disparo->filtro)->get();

        return $inscritos
            ->unique('contato_id')
            // Sem telefone válido não há para onde enviar.
            ->filter(fn (Inscrito $inscrito) => $inscrito->contato->telefoneNoFormatoInternacional() !== null)
            ->values();
    }
}
