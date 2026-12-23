# Contrato do gateway de e-mail

Única parte do pacote que fala com o Resend. O resto depende só da interface, e os testes usam uma falsa.

```php
namespace Andremellow\Feedback\Contracts;

interface MailGateway
{
    public function send(OutboundEmail $email): SendResult;

    public function retrieveReceived(string $providerEmailId): ?InboundEmail;

    /** @return iterable<InboundSummary> */
    public function listReceived(CarbonImmutable $from, CarbonImmutable $until): iterable;

    /** @param array<string, string> $headers */
    public function verifyWebhook(string $rawBody, array $headers): bool;
}
```

| Objeto | Campos |
| --- | --- |
| `OutboundEmail` | `from`, `to` (um só), `replyTo`, `subject`, `text`, `headers` (inclui `List-Unsubscribe`), `idempotencyKey` (`fb-{public_code}`) |
| `SendResult` | `outcome` (`Accepted`, `Rejected`, `NotSent`, `Unknown`), `providerMessageId`, `code` |
| `InboundEmail` | `id`, `from`, `to`, `receivedFor`, `subject`, `text`, `headers`, `authentication` (nulo ou `spf`, `dkim`, `dmarc`), `attachmentCount` |

## Envio

Cliente HTTP do Laravel, tempo limite de 15 s, sem repetição automática, chave `sending_access`.

| Resposta do Resend | `outcome` | Linha |
| --- | --- | --- |
| `2xx` com id | `Accepted` | `sent` |
| `4xx` definitivo da mensagem (validação: `400`, `422` e afins) | `Rejected` | `failed` |
| `401` e `403` (chave, domínio ou conta) | `NotSent` | `canceled` com o código `access_refused`; também acende o alerta |
| `429` (`rate_limit_exceeded`, `daily_quota_exceeded`, `monthly_quota_exceeded`) | `NotSent` | `canceled`; cota estourada também acende o alerta |
| `408`, `409`, `425`, `5xx`, tempo esgotado, conexão caída, `2xx` sem id | `Unknown` | `needs_review` |

## Recebimento

- `retrieveReceived` e `listReceived` usam a chave `full_access`, só no servidor. O HTML recebido é descartado aqui.
- `verifyWebhook` confere `svix-id`, `svix-timestamp` e `svix-signature` sobre o corpo bruto, tolerância de 300 s.
- Erros nunca carregam endereço, corpo ou chave em mensagem ou log.
