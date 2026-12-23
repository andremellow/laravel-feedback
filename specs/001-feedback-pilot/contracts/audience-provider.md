# Contrato do adaptador

O app implementa uma classe e a registra em `config/feedback.php` (`audience_provider`). Cada app declara os seus próprios grupos. O que mais é preciso para instalar está em [Instalar em um app novo](../plan.md#instalar-em-um-app-novo).

```php
namespace Andremellow\Feedback\Contracts;

use Andremellow\Feedback\Data\Contact;
use Andremellow\Feedback\Data\Evaluation;
use Andremellow\Feedback\Data\SegmentDefinition;
use Carbon\CarbonImmutable;

interface AudienceProvider
{
    /** @return list<SegmentDefinition> */
    public function segments(): array;

    /**
     * Ids that may belong to the segment, newest account first, in stable order.
     *
     * @return iterable<string>
     */
    public function candidates(string $segmentKey, CarbonImmutable $now): iterable;

    public function evaluate(string $subjectId, string $segmentKey, CarbonImmutable $now): Evaluation;

    /** Resolved only at send or panel display time; never persisted as plain text. */
    public function contact(string $subjectId): ?Contact;

    /**
     * Did the account come back, by this segment's measure? Used only in the report.
     * ReReminder: groups 1 and 2 = created a task; group 3 = any activity.
     */
    public function activatedBetween(string $subjectId, string $segmentKey, CarbonImmutable $from, CarbonImmutable $until): bool;
}
```

| Objeto | Campos |
| --- | --- |
| `SegmentDefinition` | `key`, `label`, `description`, `contact` (`ContactPolicy::Email` ou `ReportOnly`), `templateKey` (grupos podem compartilhar: no ReReminder, 1 e 2 usam o mesmo e o 3 tem o seu) |
| `Evaluation` | `outcome` (`Eligible`, `NotEligible`, `ReportOnly`), `reason` (código curto, ex.: `signal_incomplete`, `outside_window`, `invited_account`), `attributes` (recortes booleanos, ex.: `setup_completed`, que no ReReminder quer dizer "concluiu ou pulou") |
| `Contact` | `email`, `locale`, `firstName` (opcional), `accountCreatedAt` |

Regras:

- `description` é obrigatória e **aparece no MCP**: é por ela que o assistente sabe o que é o grupo. Escreva a regra em palavras, como texto fixo no código. Exemplo de redação: "parado há mais de 15 dias" (é só o jeito de escrever; os prazos dos grupos são os da [spec](../spec.md)). Se a regra mudar, a descrição muda junto. Sem dado pessoal: o pacote recusa e-mail, link e sequência de 8 ou mais dígitos, mas não reconhece nomes, então isso é cuidado de quem escreve a classe.
- `Contact::locale` é o idioma efetivo da pessoa (escolhido; senão, o do aparelho; senão nulo). O pacote usa o modelo desse idioma e, sem ele, o idioma padrão da configuração.

- `evaluate` é chamado de novo imediatamente antes do envio.
- Se o app não consegue afirmar o sinal, devolve `ReportOnly`; nunca `Eligible` por padrão.
- O pacote aplica por cima: descadastro, contato já feito, envio desligado e teto.
- `reason` e nomes de recortes aparecem no MCP: não podem conter dado pessoal. O pacote só aceita `[a-z0-9_]`.
- O app chama `Feedback::forget($subjectId)` ao apagar uma conta.

## Etapa posterior: push

**Não faz parte da primeira versão.** Fica aqui o desenho, para entrar só com acréscimos: este contrato, o valor `ContactPolicy::Push`, a chave `push_channel` no config e o valor `push` na coluna `channel`. O `AudienceProvider` não muda. O app guarda os aparelhos e o aceite; o pacote nunca vê tokens de push.

```php
interface PushChannel
{
    public function reach(string $subjectId): PushReach; // Reachable, NoConsent, NoDevice

    public function send(string $subjectId, PushMessage $message): PushOutcome; // Accepted, Rejected, Unknown
}
```

`PushMessage`: `title`, `body`, `reference` (código do envio). O app envia em prioridade normal (sem `high` nem `time-sensitive`) para os aparelhos aceitos da conta, nas plataformas que permitir (no ReReminder, `ios` e `android`; `reach` sem aparelho permitido devolve `NoDevice`): `Accepted` se ao menos um aceitar, `Unknown` se não der para saber, `Rejected` se todos recusarem. O push não tem chave de idempotência nem usa a cota do Resend: resultado incerto nunca repete, e a conversa nasce encerrada, só para o relatório.
