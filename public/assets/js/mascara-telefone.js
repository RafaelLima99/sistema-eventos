// Máscara de telefone: em todo campo com o atributo data-mascara-telefone,
// "81999990000" vira "(81) 99999-0000" enquanto a pessoa digita.
// Fixo (10 dígitos): "8133330000" vira "(81) 3333-0000".
document.addEventListener('DOMContentLoaded', function () {
    function aplicarMascara(campo) {
        // Só os números, no máximo 11 (DDD + 9 dígitos).
        var digitos = campo.value.replace(/\D/g, '').slice(0, 11);

        var ddd = digitos.slice(0, 2);
        var numero = digitos.slice(2);

        // Ainda digitando o DDD: não formata.
        if (numero === '') {
            campo.value = ddd;
            return;
        }

        // Celular (9 dígitos) tem 5 antes do hífen; fixo (8 dígitos), 4.
        var tamanhoAntesDoHifen = numero.length === 9 ? 5 : 4;
        var antesDoHifen = numero.slice(0, tamanhoAntesDoHifen);
        var depoisDoHifen = numero.slice(tamanhoAntesDoHifen);

        campo.value = '(' + ddd + ') ' + antesDoHifen;

        // O hífen só aparece quando já tem dígito depois dele.
        if (depoisDoHifen !== '') {
            campo.value += '-' + depoisDoHifen;
        }
    }

    document.querySelectorAll('[data-mascara-telefone]').forEach(function (campo) {
        campo.addEventListener('input', function () {
            aplicarMascara(campo);
        });

        // Formata também o valor que já veio preenchido (ex.: depois de um erro de validação).
        aplicarMascara(campo);
    });
});
