<?php

namespace App\Jobs;

use App\Models\Automacao;
use App\Models\Inscrito;
use App\Services\ChatwootService;
use App\Services\WhatsappTemplateService;
use App\Services\WhatsappVariaveisService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

/**
 * Envia o WhatsApp de uma automação para um inscrito, pelo Chatwoot.
 *
 * Roda na fila (container "queue"), fora do webhook e do agendador: a Hotmart e a Greatpages recebem
 * a resposta na hora, sem esperar o Chatwoot. Se o envio falhar, a fila tenta de novo.
 */
class EnviarWhatsappDaAutomacao implements ShouldQueue
{
    use Queueable;

    /**
     * Quantas vezes tenta enviar antes de desistir (o job vai para a tabela failed_jobs).
     */
    public int $tries = 3;

    /**
     * Espera entre as tentativas, em segundos: 1 minuto e depois 5 minutos.
     *
     * @var list<int>
     */
    public array $backoff = [60, 300];

    public function __construct(
        public Automacao $automacao,
        public Inscrito $inscrito,
    ) {}

    public function handle(
        WhatsappTemplateService $whatsappTemplateService,
        WhatsappVariaveisService $whatsappVariaveisService,
        ChatwootService $chatwootService,
    ): void {
        $mensagem = $this->automacao->whatsappMensagem;

        // Idioma, categoria e texto do template vêm da Meta. Só template aprovado pode ser enviado.
        $template = $whatsappTemplateService->buscarAprovadoPorNome($mensagem->nome_template_meta)
            ?? throw new RuntimeException("O template \"{$mensagem->nome_template_meta}\" não está aprovado na Meta.");

        // Valor de cada {{n}} do template para este inscrito (ex.: [1 => 'Ana', 2 => 'Summit']).
        $variaveisPreenchidas = $whatsappVariaveisService->preencher($mensagem, $this->inscrito, $template['total_variaveis']);

        $chatwootService->enviarMensagemWhatsapp(
            contato: $this->inscrito->contato,
            template: $template,
            variaveis: $variaveisPreenchidas,
            texto: $whatsappVariaveisService->montarTexto($template['corpo'], $variaveisPreenchidas),
        );
    }
}
