// Formulário de disparo: destaca os eventos marcados e filtra a lista de eventos pela busca.
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('fDisparo');
    if (!form) return;

    var listaEventos = document.getElementById('listaEventos');
    var busca = document.getElementById('buscaEvento');

    // Destaca (classe "on") os eventos que estão marcados.
    function atualizarTela() {
        listaEventos.querySelectorAll('.ev-opt').forEach(function (opcao) {
            var input = opcao.querySelector('input');
            if (input) opcao.classList.toggle('on', input.checked);
        });
    }

    // Qualquer clique em um checkbox do formulário atualiza a tela.
    form.addEventListener('change', atualizarTela);

    // Esconde os eventos cujo nome não tem o texto digitado.
    busca.addEventListener('input', function () {
        var termo = busca.value.trim().toLowerCase();
        listaEventos.querySelectorAll('.ev-opt').forEach(function (evento) {
            evento.classList.toggle('d-none', evento.textContent.toLowerCase().indexOf(termo) === -1);
        });
    });

    // Ao abrir a página (na edição ou depois de um erro de validação), já mostra o que vem marcado.
    atualizarTela();
});
