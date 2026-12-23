# Modelo de dados

Todas as tabelas com prefixo `feedback_`. O pacote nunca lê nem escreve tabelas do app. `subject_id` é texto (serve para id numérico ou UUID) e **nunca sai pelo MCP**. Códigos públicos são ULID aleatórios. Endereço de e-mail não é guardado; só `address_hash` (HMAC-SHA-256 do endereço em minúsculas, chave própria `FEEDBACK_HASH_KEY`). O `token_hash` dos tokens também é HMAC com essa chave. O link de descadastro usa outra (`FEEDBACK_UNSUBSCRIBE_KEY`). Ficam cifrados no banco (`encrypted` do Laravel): `raw_text`, `filtered_text` e o `body` de envios e de rascunhos.

| Tabela | Colunas principais | Chaves únicas |
| --- | --- | --- |
| `recipients` | `public_code`, `subject_id` (nulo depois de apagado), `address_hash`, `locale` | `public_code`, `subject_id` |
| `suppressions` | `address_hash`, `reason` (unsubscribed, bounced, complained, manual) | `address_hash` |
| `templates` | `key`, `channel` (só `email` na primeira versão), `purpose`, `locale` | (`key`, `locale`) |
| `template_versions` | `template_id`, `version`, `subject`, `body`, `status` (draft, published, retired), `published_by`, `published_at` | (`template_id`, `version`) |
| `conversations` | `public_code`, `recipient_id`, `segment_key`, `reply_token`, `status` (awaiting_them, awaiting_us, needs_attention, closed), `last_inbound_id`, `report_attributes` (recorte do relatório; o nome `attributes` conflita com o Eloquent) | `public_code`, `reply_token` |
| `outbound_messages` | `public_code`, `conversation_id`, `kind` (automatic, reply), `channel` (só `email` na primeira versão), `template_version_id`, `draft_id`, `subject`, `body` (cifrado), `body_hash`, `status` (pending, sending, sent, failed, needs_review, canceled), `dedupe_key`, `address_guard`, `provider_message_id`, `claimed_at`, `sent_at`, `delivered_at`, `bounced_at`, `failure_code` | `public_code`, `dedupe_key`, `address_guard`, `provider_message_id` |
| `inbound_messages` | `public_code`, `conversation_id` (nulo se desconhecida), `provider_email_id`, `from_hash`, `raw_text` (cifrado), `filtered_text` (cifrado), `attachment_count`, `status` (received, released, held, ignored_auto, unmatched, purged), `hold_reason`, `received_at` | `public_code`, `provider_email_id` |
| `reply_drafts` | `public_code`, `conversation_id`, `based_on_inbound_id`, `body` (cifrado), `body_hash`, `author_type` (token, admin), `author_ref`, `status` (proposed, approved, sent, rejected, superseded, stale) | `public_code` |
| `approvals` | `draft_id`, `body_hash`, `approved_by`, `approved_at`, `expires_at`, `consumed_at` | — |
| `access_tokens` | `id` (ULID, chave primária), `name`, `token_hash`, `scope` (routine, support), `admin_id`, `expires_at` (padrão 30 dias), `revoked_at`, `last_used_at` | `id`, `token_hash` |
| `webhook_events` | `provider_event_id` (`svix-id`), `type`, `processed_at` | `provider_event_id` |
| `quota_counters` | `period` (dia `AAAA-MM-DD` ou mês `AAAA-MM`, em UTC como a cota do Resend), `kind` (automatic, total, account, inbound), `count` | (`period`, `kind`) |
| `settings` | `sending_enabled`, `enabled_at` | linha única |
| `audit_events` | `actor_type`, `actor_ref`, `action`, `subject_code`, `meta` (sem dado pessoal) | — |

## Travas

| Regra | Como |
| --- | --- |
| Um contato automático por conta | `dedupe_key = "auto:{subject_id}"` |
| Conta recriada no mesmo e-mail | `address_guard = "auto:{address_hash}"` (nulo em respostas) |
| Uma resposta por rascunho | `dedupe_key = "reply:{draft_id}"` |
| Aviso do Resend repetido | `insertOrIgnore` por `provider_event_id` e `provider_email_id` únicos (dois avisos juntos gravam uma linha; o job de busca é único por e-mail). O evento só ganha `processed_at` depois de enfileirar; repetido sem `processed_at` é processado de novo |
| *Claim* | `UPDATE ... SET status = 'sending' WHERE id = ? AND status = 'pending'`, exigindo 1 linha afetada |
| Aval de uso único | `UPDATE approvals SET consumed_at = now() WHERE id = ? AND consumed_at IS NULL AND expires_at > now()`, exigindo 1 linha |
| Resultado tardio | grava só `WHERE status = 'sending'`; não desfaz uma revisão |
| Reserva de cota | Na mesma transação do *claim*, em ordem fixa (para não travar): `insertOrIgnore` das linhas do dia e do mês e depois, para cada contador, `UPDATE quota_counters SET count = count + 1 WHERE period = ? AND kind = ? AND count < ?`. Qualquer um sem linha afetada desfaz a transação inteira. Limites do contato automático: `automatic` < 5 a 25 e `total` < 40 no dia; `account` < `daily - app_reserve` no dia e < `monthly - app_reserve_monthly` no mês. Resposta aprovada: `total` < 40 e `account` até o limite do plano |
| Uso da conta | `account` soma envios do pacote, e-mails do app (um por destinatário) e recebidos, no dia e no mês; o que vem de fora soma sempre (`count = count + 1`, sem teto). `inbound` conta só recebidos, para o alerta. Envio cancelado depois do *claim* não devolve a vaga (erra para menos envio) |

A coluna `channel` existe para o push entrar depois sem refazer tabelas. A trava `auto:{subject_id}` não depende do canal nem do grupo: é um contato automático por conta.

Só uma linha `canceled` (nunca entregue ao provedor) pode voltar para `pending`. `sending`, `sent`, `failed` e `needs_review` nunca voltam.

## Estados de um envio

```mermaid
stateDiagram-v2
    [*] --> pending: linha criada (chave única)
    pending --> sending: claim em transação curta
    pending --> canceled: regra mudou, teto, desligado, aval vencido
    canceled --> pending: nova avaliação ou novo aval
    sending --> sent: provedor aceitou
    sending --> failed: recusa definitiva da mensagem (400, 422 e afins, sem 401, 403, 408, 409, 425 e 429)
    sending --> canceled: não foi aceito, 429 (limite por segundo ou cota), 401 ou 403 (chave, domínio ou conta)
    sending --> needs_review: tempo esgotado, 5xx, 408, 409, 425, processo caiu
    needs_review --> sent: admin confirmou no Resend
    needs_review --> failed: admin descartou
```

## Retenção (comando `feedback:purge`, diário)

| Dado | Prazo |
| --- | --- |
| `raw_text` | 30 dias |
| `filtered_text`, `body` de envios e rascunhos | 180 dias |
| Linhas sem conteúdo | enquanto a conta existir |
| `suppressions` | sem prazo |
| Conta apagada (`Feedback::forget($subjectId)`) | apaga conteúdo na hora, zera `subject_id` e troca `dedupe_key` por `forgotten:{public_code}`; `address_guard` continua barrando novo contato |
