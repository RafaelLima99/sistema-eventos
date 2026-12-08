<?php

namespace App\Services;

use App\Models\Inscrito;
use App\Models\WhatsappMensagem;

/**
 * Preenche as variáveis ({{1}}, {{2}}…) dos templates de WhatsApp com os dados do inscrito e do evento.
 *
 * Na mensagem de WhatsApp, cada variável aponta para um campo do sistema (WhatsappMensagem::CAMPOS_DO_SISTEMA).
 * Ex.: variaveis_template = [1 => 'nome_inscrito', 2 => 'nome_evento'].
 */
class WhatsappVariaveisService
{
    /**
     * Valor de cada variável do template para este inscrito.
     *
     * Ex.: [1 => 'nome_inscrito', 2 => 'nome_evento'] => [1 => 'Ana Silva', 2 => 'Summit de Marketing'].
     *
     * @param  int  $totalDeVariaveis  quantas variáveis o template tem na Meta: a Meta recusa o envio se a quantidade for diferente
     * @return array<int, string>
     */
    public function preencher(WhatsappMensagem $mensagem, Inscrito $inscrito, int $totalDeVariaveis): array
    {
        $evento = $inscrito->evento;

        // Valor de cada campo do sistema (mesmas chaves de WhatsappMensagem::CAMPOS_DO_SISTEMA).
        $valores = [
            'nome_inscrito' => $inscrito->contato->nome,
            // Ainda não existe um campo de responsável no sistema.
            'responsavel' => null,
            'nome_evento' => $evento->titulo,
            'data_evento' => $evento->data_evento->format('d/m/Y'),
            'horario' => $evento->hora_inicio,
            'local' => $evento->local,
            'local_cidade' => "{$evento->local} – {$evento->cidade}/{$evento->uf->value}",
            'link_inscricao' => $evento->link_inscricao,
            'link_pagamento' => $evento->link_pagamento,
        ];

        $variaveisPreenchidas = [];

        // Para cada {{n}} do template, pega o valor do campo escolhido. Ex.: 1 => 'nome_inscrito' vira 1 => 'Ana Silva'.
        // Só as posições que o template tem: posições a mais salvas na mensagem são ignoradas.
        for ($posicao = 1; $posicao <= $totalDeVariaveis; $posicao++) {
            $campo = $mensagem->variaveis_template[$posicao] ?? null;
            $valor = $valores[$campo] ?? null;

            // A Meta recusa o envio se alguma variável estiver vazia: campo sem valor vira "-".
            $variaveisPreenchidas[$posicao] = filled($valor) ? (string) $valor : '-';
        }

        return $variaveisPreenchidas;
    }

    /**
     * Texto do template com as variáveis trocadas pelos valores.
     * É o texto que aparece na conversa do Chatwoot.
     *
     * Ex.: "Olá {{1}}!" com [1 => 'Ana'] => "Olá Ana!".
     *
     * @param  array<int, string>  $valores
     */
    public function montarTexto(string $corpoDoTemplate, array $valores): string
    {
        return preg_replace_callback(
            '/\{\{(\d+)\}\}/',
            fn (array $encontrada) => $valores[(int) $encontrada[1]] ?? '-',
            $corpoDoTemplate,
        );
    }
}
