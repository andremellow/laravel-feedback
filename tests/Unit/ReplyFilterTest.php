<?php

use Andremellow\Feedback\Support\ReplyFilter;

function filtered(string $text): ?string
{
    return (new ReplyFilter)->filter($text);
}

it('drops the quoted history', function (string $text) {
    expect(filtered($text))->toBe('Foi confuso no começo.');
})->with([
    'Gmail pt' => "Foi confuso no começo.\n\nEm ter., 22 de dez. de 2026 às 10:00, Ana <a@example.test> escreveu:\n\n> Oi!\n> Como foi?",
    'Gmail pt in two lines' => "Foi confuso no começo.\n\nEm ter., 22 de dez. de 2026 às 10:00, Ana Maria da Silva\n<a@example.test> escreveu:\n\nOi!",
    'Gmail en' => "Foi confuso no começo.\r\n\r\nOn Tue, Dec 22, 2026 at 10:00 AM Ana <a@example.test> wrote:\r\n> Hi!",
    'iPhone' => "Foi confuso no começo.\n\nEnviado do meu iPhone\n\n> Em 22 de dez. de 2026, à(s) 10:00, Ana <a@example.test> escreveu:\n> \n> Oi!",
    'Outlook pt' => "Foi confuso no começo.\n\n________________________________\nDe: Ana <a@example.test>\nEnviado: terça-feira, 22 de dezembro de 2026 10:00\nPara: Pessoa\nAssunto: Como foi?\n\nOi!",
    'Outlook pt without a line' => "Foi confuso no começo.\n\nDe: Ana <a@example.test>\nEnviado: terça-feira\nPara: Pessoa\n\nOi!",
    'Outlook en' => "Foi confuso no começo.\n\n-----Original Message-----\nFrom: Ana\nSent: Tuesday\n\nHi!",
    'Apple bold' => "Foi confuso no começo.\n\n*From:* Ana <a@example.test>\n*Date:* Tuesday\n\nHi!",
    'answer below the quote' => "Em 22 de dez. de 2026, Ana <a@example.test> escreveu:\n> Oi!\n> Como foi?\n\nFoi confuso no começo.",
]);

it('keeps answers between the lines of a quote', function () {
    expect(filtered("On Tue, Dec 22, 2026 Ana wrote:\n> Was it easy?\nYes.\n> Would you come back?\nMaybe."))->toBe("Yes.\nMaybe.");
});

it('drops the signature', function (string $text, string $expected) {
    expect(filtered($text))->toBe($expected);
})->with([
    ["Gostei.\n\n-- \nPessoa da Silva\nDiretora", 'Gostei.'],
    ["Gostei.\n\nSent from my iPhone", 'Gostei.'],
    ["Gostei.\n\nObter o Outlook para iOS", 'Gostei.'],
    ["Gostei.\n\nAbraços,\nPessoa da Silva\nEmpresa Tal\nRua das Flores, 10", "Gostei.\n\nAbraços,"],
    ["Gostei.\n\nObrigada!\nPessoa da Silva", "Gostei.\n\nObrigada!"],
    ["Gostei.\nvaleu\npessoa", "Gostei.\nvaleu"],
    ["Fine.\n\nBest regards,\n\nPerson Doe\nCEO", "Fine.\n\nBest regards,"],
    ["Gostei.\n\nEnviado do meu celular Samsung Galaxy", 'Gostei.'],
    ["Gostei.\n\nEnviado do Yahoo Mail para iPhone", 'Gostei.'],
    ["Gostei.\n\nAbraços,\nPessoa da Silva\nPS: o som é baixo.", "Gostei.\n\nAbraços,\nPS: o som é baixo."],
    ["Gostei.\n\nAtenciosamente,\nPessoa\nDiretora de vendas online\nObs.: uso no iPad.", "Gostei.\n\nAtenciosamente,\nObs.: uso no iPad."],
]);

it('never takes a complaint for history or for a signature', function (string $text) {
    expect(filtered($text))->toBe($text);
})->with([
    "Em resumo, o que o meu chefe escreveu:\no app perde os lembretes.",
    "Em 2 palavras, minha filha escreveu:\nnão gostei.",
    "On the whole, what my boss wrote:\nit loses reminders.",
    "Enviado de meu chefe, o pedido é um só:\nque o som toque.",
    "Enviado pelo celular, o anexo não abre.\nTentei duas vezes.",
    "Obrigado.\nPorém\no app fecha quando salvo.",
    "Obrigado.\nMas\nele fecha.",
    "Obrigada!\nFecha sozinho\nquando salvo um lembrete novo",
    "Thanks.\nHowever\nit closes when I save.",
    "Abraços,\nmas o som não toca.",
]);

it('keeps what was said right before the quoted history', function () {
    expect(filtered("Em casa uso muito.\n\nEm ter., 22 de dez. de 2026 às 10:00, Ana <a@example.test> escreveu:\n\nOi!"))->toBe('Em casa uso muito.');
});

it('hides what identifies a person or leads outside', function (string $text, string $expected) {
    expect(filtered("Olha: {$text}"))->toBe("Olha: {$expected}");
})->with([
    ['pessoa@example.test', '[email]'],
    ['pessoa @ example . com', '[email]'],
    ['pessoa (arroba) example (ponto) com', '[email]'],
    ['pessoa arroba example ponto com', '[email]'],
    ["pes\u{200B}soa@exam\u{00AD}ple.com", '[email]'],
    ['ｐｅｓｓｏａ＠ｅｘａｍｐｌｅ．ｃｏｍ', '[email]'],
    ['https://example.test/a?b=c', '[link]'],
    ['www.example.test/x', '[link]'],
    ['example.com/x', '[link]'],
    ['example[.]com', '[link]'],
    ['example . com', '[link]'],
    ['example (ponto) com', '[link]'],
    ['wa.me/5511912345678', '[link]'],
    ['123.456.789-09', '[document]'],
    ['12.345.678/0001-95', '[document]'],
    ['(11) 91234-5678', '[phone]'],
    ['11 91234 5678', '[phone]'],
    ['91234-5678', '[phone]'],
    ['+351 912 345 678', '[phone]'],
    ['１１ ９１２３４-５６７８', '[phone]'],
    ['1234567890123456', '[number]'],
    ['1-2-3-4-5-6-7-8', '[number]'],
    ['2024 2025 2026', '[number]'],
    ['123e4567-e89b-12d3-a456-426614174000', '[number]'],
    ['123E4567e89b12d3a456426614174000', '[number]'],
    ['pessoa arroba gmail', '[email]'],
    ['pessoa (arroba) hotmail.', '[email].'],
]);

it('keeps what people write every day', function (string $text) {
    expect(filtered($text))->toBe($text);
})->with([
    'Achei difícil. Me ajuda? Ficou ruim. Com certeza. Em vez disso. De novo.',
    'It broke. In the end. To be fair. It works.',
    'Uso das 08:30 às 22:15, desde 22/12/2026, umas 3 ou 4 vezes por dia.',
    'Paguei R$ 1.234,56 em 2026. Nota 10/10, versão 2.14.1.',
    'Das 09:00 - 18:00 eu trabalho. Foi igual em 2024, 2025 e 2024-2025.',
    "Obrigado!\nO lembrete de ontem não tocou.\nTentei de novo e nada.",
    "Em resumo: gostei.\nDe: manhã uso mais.",
    'Fiquei na dúvida... at first I was lost, then ok.',
    'Gostei muito 👍🏽 é ótimo!',
    '😀',
]);

it('finds nothing to read', function (string $text) {
    expect(filtered($text))->toBeNull();
})->with(['', " \n\t ", '> only a quote', "\u{200B}\u{2060}", 'pessoa@example.test', '...', 'Sent from my iPhone']);

it('survives broken and hostile text quickly', function (string $text) {
    $start = hrtime(true);
    $result = filtered($text);

    expect(preg_last_error())->toBe(PREG_NO_ERROR)
        ->and(mb_check_encoding((string) $result, 'UTF-8'))->toBeTrue()
        ->and((hrtime(true) - $start) / 1e9)->toBeLessThan(2.0);
})->with([
    'broken UTF-8' => fn () => "ol\xE1 mundo \xFF",
    'a' => fn () => str_repeat('a', 20000),
    'a.' => fn () => str_repeat('a.', 10000),
    'a-' => fn () => str_repeat('a-', 10000),
    'growing' => fn () => str_repeat("\u{FDFA}", 20000),
    'a .' => fn () => str_repeat('a . ', 5000),
    'digits' => fn () => str_repeat('1 ', 10000),
    'at' => fn () => str_repeat('a at ', 4000),
    'at signs' => fn () => str_repeat('a@', 10000),
    'spaces' => fn () => 'a'.str_repeat(' ', 19990).'b',
    'lines' => fn () => str_repeat("\n", 19990).'b',
    'headers' => fn () => str_repeat("Em de dez\n", 2000),
    'from lines' => fn () => str_repeat("De: x\n", 3000),
    'closings' => fn () => str_repeat("abraços\n", 2500),
    'phones' => fn () => str_repeat('+1 (', 5000),
]);

it('never lets a private value through a long text', function () {
    $result = filtered(str_repeat('texto normal ', 500).'pessoa@example.test (11) 91234-5678 '.str_repeat('a . ', 2000));

    expect($result)->toContain('[email]')->toContain('[phone]')->toContain('texto normal')->not->toContain('91234');
});
