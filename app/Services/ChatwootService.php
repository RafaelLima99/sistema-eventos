<?php

namespace App\Services;

use App\Models\Contato;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Envia mensagens de WhatsApp pelo Chatwoot (o Chatwoot repassa para a API oficial da Meta).
 *
 * Cada contato do sistema tem uma única conversa no Chatwoot, dentro da caixa de entrada (Inbox) do WhatsApp.
 * Assim, a resposta do cliente sempre cai na mesma conversa que recebeu a mensagem.
 *
 * Os IDs do Chatwoot (chatwoot_contato_id e chatwoot_conversa_id) ficam salvos no contato para não consultar
 * a API a cada envio. Eles podem ser renovados: se o Chatwoot for apagado ou reinstalado, o sistema procura
 * (ou cria) o contato e a conversa de novo pelo telefone e salva os novos IDs.
 *
 * Credenciais no .env: CHATWOOT_URL, CHATWOOT_API_TOKEN, CHATWOOT_ACCOUNT_ID e CHATWOOT_INBOX_ID (ver config/services.php).
 */
class ChatwootService
{
    /**
     * Envia uma mensagem de WhatsApp para o contato, usando um template aprovado pela Meta.
     * Se o Chatwoot responder com erro, lança exceção (o job que chamou tenta de novo).
     *
     * @param  array<string, mixed>  $template  template aprovado, como vem do WhatsappTemplateService
     * @param  array<int, string>  $variaveis  valor de cada variável do template (ex.: [1 => 'Ana'])
     * @param  string  $texto  o template com as variáveis preenchidas: é o que aparece na conversa do Chatwoot
     */
    public function enviarMensagemWhatsapp(Contato $contato, array $template, array $variaveis, string $texto): void
    {
        // Sem IDs salvos, ou com IDs que não valem mais: procura ou cria o contato e a conversa no Chatwoot.
        if (! $this->conversaSalvaEstaValida($contato)) {
            $contatoNoChatwoot = $this->buscarContatoPeloTelefone($contato) ?? $this->criarContato($contato);
            $conversaId = $this->buscarConversaDoContato($contatoNoChatwoot['id']) ?? $this->criarConversa($contatoNoChatwoot);

            // Salva os IDs no contato: nos próximos envios, não precisa procurar de novo.
            $contato->update([
                'chatwoot_contato_id' => $contatoNoChatwoot['id'],
                'chatwoot_conversa_id' => $conversaId,
            ]);
        }

        // Cria a mensagem na conversa do contato. O Chatwoot repassa o template para a Meta, que entrega no WhatsApp.
        $this->api()->post("conversations/{$contato->chatwoot_conversa_id}/messages", [
            // Texto que aparece na conversa do Chatwoot (o cliente recebe o template montado pela Meta).
            'content' => $texto,
            // Mensagem saindo da empresa para o cliente.
            'message_type' => 'outgoing',
            // Template aprovado na Meta e o valor de cada {{n}} dele.
            'template_params' => [
                'name' => $template['nome'],
                'category' => $template['categoria_meta'],
                'language' => $template['idioma'],
                // (object): as variáveis vão como {"1": "Ana", "2": "Summit"}.
                'processed_params' => ['body' => (object) $variaveis],
            ],
        ])->throw();
    }

    /**
     * Confere se a conversa salva no contato ainda existe no Chatwoot e é deste contato.
     *
     * Depois de reinstalar o Chatwoot, os IDs recomeçam do 1: o ID salvo pode não existir mais
     * ou, pior, ser a conversa de outra pessoa. Por isso confere o telefone de quem está na conversa.
     */
    private function conversaSalvaEstaValida(Contato $contato): bool
    {
        // Verifica se o contato tem os IDs do Chatwoot salvos (no primeiro envio, ainda não tem).
        if (! $contato->chatwoot_contato_id || ! $contato->chatwoot_conversa_id) {
            return false;
        }

        // Busca no Chatwoot a conversa salva no contato, com a caixa de entrada e o contato que está nela.
        $resposta = $this->api()->get("conversations/{$contato->chatwoot_conversa_id}");

        // A conversa não existe mais (ex.: o Chatwoot foi reinstalado).
        if ($resposta->notFound()) {
            return false;
        }

        $conversa = $resposta->throw()->json();

        // A conversa é de outra caixa de entrada (ex.: outro número de WhatsApp ou o chat do site).
        if ($conversa['inbox_id'] !== (int) config('services.chatwoot.inbox_id')) {
            return false;
        }

        // A pessoa na conversa ("sender") tem outro telefone: é a conversa de outra pessoa.
        $telefoneDaConversa = $conversa['meta']['sender']['phone_number'] ?? null;

        // Compara com os dois formatos do celular (com e sem o 9): o Chatwoot pode ter salvo o número sem o 9.
        if (! in_array($telefoneDaConversa, $this->formatosDoTelefone($contato), true)) {
            return false;
        }

        return true;
    }

    /**
     * Procura no Chatwoot o contato com o mesmo telefone.
     *
     * @return array<string, mixed>|null o contato do Chatwoot, ou null se não existir
     */
    private function buscarContatoPeloTelefone(Contato $contato): ?array
    {
        $formatosDoTelefone = $this->formatosDoTelefone($contato);

        // Procura pelos 8 últimos dígitos, que são iguais com ou sem o 9 (ver formatosDoTelefone()).
        // A busca do Chatwoot acha quem tem esse trecho no telefone; depois confere o número inteiro.
        $contatos = $this->api()
            ->get('contacts/search', ['q' => substr($formatosDoTelefone[0], -8)])
            ->throw()
            ->json('payload') ?? [];

        // Dos contatos encontrados, devolve o que tem o telefone igual (com ou sem o 9).
        // A busca também traz outras pessoas com o mesmo final, ex.: de outro DDD.
        foreach ($contatos as $contatoNoChatwoot) {
            if (in_array($contatoNoChatwoot['phone_number'], $formatosDoTelefone, true)) {
                return $contatoNoChatwoot;
            }
        }

        // Ninguém com o mesmo telefone: o contato ainda não existe no Chatwoot.
        return null;
    }

    /**
     * Cria o contato no Chatwoot, já ligado à caixa de entrada do WhatsApp.
     *
     * @return array<string, mixed> o contato criado
     */
    private function criarContato(Contato $contato): array
    {
        // O e-mail não é enviado: o Chatwoot recusa e-mail repetido, e outro contato de lá pode já ter este e-mail.
        return $this->api()->post('contacts', [
            'inbox_id' => (int) config('services.chatwoot.inbox_id'),
            'name' => $contato->nome,
            'phone_number' => $contato->telefoneNoFormatoInternacional(),
        ])->throw()->json('payload.contact');
    }

    /**
     * Procura a conversa do contato na caixa de entrada do WhatsApp.
     * Se ele tiver mais de uma, usa a mais recente: é nela que o Chatwoot coloca as respostas do cliente.
     *
     * @return int|null o ID da conversa, ou null se ele ainda não tiver conversa
     */
    private function buscarConversaDoContato(int $contatoNoChatwootId): ?int
    {
        $conversas = $this->api()
            ->get("contacts/{$contatoNoChatwootId}/conversations")
            ->throw()
            ->json('payload') ?? [];

        // Só as conversas da caixa de entrada do WhatsApp (o contato pode ter conversas em outros canais, ex.: chat do site).
        $conversasDoWhatsapp = collect($conversas)->where('inbox_id', (int) config('services.chatwoot.inbox_id'));

        // Ainda não tem conversa no WhatsApp.
        if ($conversasDoWhatsapp->isEmpty()) {
            return null;
        }

        // A mais recente é a de maior ID.
        return $conversasDoWhatsapp->max('id');
    }

    /**
     * Cria a conversa do contato na caixa de entrada do WhatsApp.
     *
     * @param  array<string, mixed>  $contatoNoChatwoot
     * @return int o ID da conversa criada
     */
    private function criarConversa(array $contatoNoChatwoot): int
    {
        return $this->api()->post('conversations', [
            'inbox_id' => (int) config('services.chatwoot.inbox_id'),
            'contact_id' => $contatoNoChatwoot['id'],
            // No WhatsApp, o source_id é o telefone sem o "+" (é assim que o Chatwoot identifica o contato na caixa de entrada).
            'source_id' => ltrim($contatoNoChatwoot['phone_number'], '+'),
            'status' => 'open',
        ])->throw()->json('id');
    }

    /**
     * Formatos em que o telefone do contato pode estar salvo no Chatwoot.
     *
     * Celular do Brasil pode estar com ou sem o 9: quando o cliente manda mensagem primeiro, o WhatsApp
     * às vezes informa o número sem o 9, e o Chatwoot cria o contato assim.
     * Ex.: "+5511987654321" => ["+5511987654321", "+551187654321"].
     *
     * @return list<string>
     */
    private function formatosDoTelefone(Contato $contato): array
    {
        $telefone = $contato->telefoneNoFormatoInternacional()
            ?? throw new RuntimeException("O contato {$contato->id} não tem um telefone válido para o WhatsApp.");

        // Celular com o 9 ("+55" + DDD + 9 dígitos = 14 caracteres): tira o 9 que vem depois do DDD.
        if (strlen($telefone) === 14) {
            return [$telefone, substr($telefone, 0, 5).substr($telefone, 6)];
        }

        return [$telefone];
    }

    /**
     * Cliente HTTP já apontando para a conta do Chatwoot, com o token.
     */
    private function api(): PendingRequest
    {
        $url = rtrim((string) config('services.chatwoot.url'), '/');
        $contaId = config('services.chatwoot.account_id');

        return Http::baseUrl("{$url}/api/v1/accounts/{$contaId}")
            // Cabeçalho de autenticação aceito por todas as versões do Chatwoot.
            ->withHeaders(['api_access_token' => config('services.chatwoot.token')])
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(10);
    }
}
