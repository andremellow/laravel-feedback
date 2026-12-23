# Pesquisa — 2026-12-22

## Resend (documentação oficial lida em 22/12/2026)

| Tema | Fato | Fonte |
| --- | --- | --- |
| Recebimento no plano grátis | Disponível | [pricing](https://resend.com/pricing) |
| Cota | Enviado **e** recebido contam. Grátis: 100/dia (dia UTC) e 3.000/mês, 3 domínios | [cotas](https://resend.com/docs/knowledge-base/account-quotas-and-limits) |
| Plano seguinte | Pro a partir de US$ 20/mês, 50.000/mês, sem limite diário | [pricing](https://resend.com/pricing) |
| MX | Recomendado subdomínio próprio; MX na raiz pode quebrar o e-mail existente | [custom domains](https://resend.com/docs/dashboard/receiving/custom-domains) |
| Webhook `email.received` | Traz só metadados (`data.email_id`, `from`, `to`, `received_for`, `message_id`, `subject`, `attachments`); sem corpo nem cabeçalhos | [email.received](https://resend.com/docs/webhooks/emails/received) |
| Conteúdo | `GET /emails/receiving/{id}` devolve `text`, `html`, `headers`, `authentication` | [retrieve](https://resend.com/docs/api-reference/emails/retrieve-received-email) |
| Assinatura | Cabeçalhos `svix-id`, `svix-timestamp`, `svix-signature`, corpo bruto | [verify](https://resend.com/docs/webhooks/verify-webhooks-requests) |
| Reentregas | Imediato, 5 s, 5 min, 30 min, 2 h, 5 h, 10 h, 10 h; endpoint que só falha é desativado | [retries](https://resend.com/docs/webhooks/retries-and-replays) |
| Idempotência | Cabeçalho `Idempotency-Key`, 1–256 caracteres, 24 h; mesmo key com corpo diferente ou em andamento dá `409` | [idempotency](https://resend.com/docs/dashboard/emails/idempotency-keys) |
| Listagem de recebidos | `GET /emails/receiving`, `limit` até 100, `after`/`before`, filtros `to`, `start_date`, `end_date` | [list](https://resend.com/docs/api-reference/emails/list-received-emails) |
| Retenção no Resend | 30 dias (Free, Pro, Scale); não achei exclusão de recebidos por API | [cotas](https://resend.com/docs/knowledge-base/account-quotas-and-limits) |
| Permissão de chave | `sending_access` não lê recebidos; ler exige `full_access` | [permissions](https://resend.com/docs/dashboard/api-keys/permissions) |
| Limite da API | 10 requisições/s por conta, `429` com `retry-after` | [rate limit](https://resend.com/docs/api-reference/rate-limit) |
| Descadastro | `List-Unsubscribe` + `List-Unsubscribe-Post: List-Unsubscribe=One-Click` | [unsubscribe](https://resend.com/docs/dashboard/emails/add-unsubscribe-to-transactional-emails) |

SDK instalado no ReReminder (`resend/resend-php` 1.19.0): tem `WebhookSignature::verify()` (tolerância de 300 s) e `emails->receiving`. `Resend::client()` cria o cliente HTTP **sem tempo limite**; por isso o gateway do pacote chama a API pelo cliente HTTP do Laravel e usa o SDK só para verificar a assinatura.

### Segunda rodada (mesmo dia)

| Tema | Fato | Fonte |
| --- | --- | --- |
| Endereços no recebimento | Um domínio com recebimento aceita **qualquer** endereço dele. Não achei opção para restringir endereços ou bloquear remetentes; a lista de bloqueio vale para envio. Caixas ("Inboxes", 3 no grátis) organizam um endereço, sem dizer que barram os outros, e não servem para um endereço por conversa | [receiving](https://resend.com/docs/dashboard/receiving/introduction), [suppressions](https://resend.com/docs/dashboard/emails/email-suppressions), [inboxes](https://resend.com/docs/dashboard/inboxes/introduction) |
| Autenticação do recebido | `authentication` é objeto ou nulo, com `spf`, `dkim`, `dmarc` em `pass`, `fail`, `gray`, `processing_failed`, `unknown`; vem do servidor que recebe | [retrieve](https://resend.com/docs/api-reference/emails/retrieve-received-email) |
| Erros | `429`: `rate_limit_exceeded`, `daily_quota_exceeded`, `monthly_quota_exceeded`. `409`: `concurrent_idempotent_requests`, `invalid_idempotent_request` | [errors](https://resend.com/docs/api-reference/errors) |
| Contagem | Cada destinatário (`To`, `CC`, `BCC`) conta como um e-mail | [cotas](https://resend.com/docs/knowledge-base/account-quotas-and-limits) |

Envio padrão do Laravel (`ResendTransport`, instalado no ReReminder): chama `emails->send` sem opções, portanto sem o cabeçalho HTTP `Idempotency-Key`, sem tempo limite e devolvendo qualquer falha como a mesma exceção. É o motivo do desvio registrado na spec.

Não verificado: plano atual e uso da conta Resend; estado padrão do rastreio de abertura/clique; entrega duplicada e ordem dos webhooks (o desenho assume que ambos acontecem); se o `message_id` devolvido permite montar `In-Reply-To` (não documentado).

## Apple (vale para a etapa posterior, push)

A diretriz [4.5.4](https://developer.apple.com/app-store/review/guidelines/) exige aceite explícito para push promocional, com forma de sair (conferido por busca, não pela página inteira). O push atual do ReReminder é de lembretes e usa nível "time sensitive": o retorno precisa de um envio próprio, em prioridade normal.

O app de celular (`MobileShell`: iPhone, iPad **e Android**) registra push; no computador e na web a chamada não faz nada. `RegisterPushDeviceRequest` aceita `ios`, `android`, `macos`, `web`. A permissão pedida no login é para lembretes, não vale como aceite de aviso promocional. Google Play: a busca não achou seção própria para aceite de push; valem as regras gerais contra mensagem não pedida e o uso de notificação para funções do próprio app ([política do programa](https://support.google.com/googleplay/android-developer/answer/17190352?hl=en), conferido só pelo resumo da busca).

## ReReminder (somente leitura, commit `ee89e3f`)

- Admin: painel `/control-center` com `auth:web` + `can:access-control-center`, em Blade, sem Livewire nem Flux.
- MCP administrativo em `/control-center/mcp`, com token Sanctum. `RejectAdministrativeToken` só recusa a ability administrativa antiga: **um token Sanctum novo, com outra ability, passaria nas rotas comuns da API** como se fosse a própria pessoa administradora. Por isso o pacote usa tokens próprios, fora do Sanctum.
- Atividade: `history_events` registra quem, o quê e quando na mesma transação da mudança. Serve para criar, concluir e reagendar, com um limite: operações sincronizadas entram como ação da pessoa **na hora da sincronização** (`ApplySyncOperation::recordHistory` não passa `occurred_at`, e o pedido de sincronização não tem hora). Ações por MCP também contam como da pessoa. No app, o aviso local que se repete e o adiar de 10 min não geram operação de sincronização; no servidor, o disparo de lembretes não grava histórico. Apple TV não conferida.
- `CompleteAccountSetup` grava o mesmo campo para quem concluiu ou pulou; contas convidadas já nascem marcadas.
- Configuração inicial: `users.setup_completed_at` (contas anteriores ao recurso foram marcadas como concluídas).
- Idioma: `users.language` (escolha da pessoa ou do suporte; nulo = seguir o aparelho) e `users.locale` (último `Accept-Language` de um app, gravado pelo middleware `RememberUserLocale` só em chamadas autenticadas da API). `WorkosIdentityService::create` não grava idioma. Quantas contas em produção estão sem nenhum dos dois: não verificado.
- E-mail: mailer `resend`; push por FCM. Fila `database`; produção em Laravel Cloud.
- Política de privacidade cita o Resend só para lembretes e convites.
- O parecer anterior apontava `--releases` duplicado em `control-center:mcp-token` como erro provável. Pelo código do Symfony, duas opções iguais (só a descrição muda) são aceitas. Não é bloqueio; comando não executado.

Segunda rodada (commit `5706a8c`): registro de push no Android confirmado; idioma do aparelho gravado só em chamadas autenticadas da API (`bootstrap/app.php`). Nas buscas em `apps/desktop` e `apps/apple` não achei reagendamento automático sem clique; busca não é prova.

## Pacotes de referência

| Base | O que dá | Licença de UI | Situação |
| --- | --- | --- | --- |
| Oceanix SDK (`oceanix/platform` 0.1.x) | Estrutura de pacote completa: config, contratos, telas Livewire, rotas configuráveis, versão por tag, comandos de instalar e diagnosticar | Livewire 4 + Flux **grátis** | **Recomendada** |
| `laravel-tasks` | Rotas/prefixo configuráveis, Gate que nega se faltar | Declara só Flux grátis, mas usa `flux:editor`, que é **Pro** | Aproveitar só a ideia de rotas e Gate |
| Yes We Eat (`resources/views/components`) | Telas e desenho próprios | Exige Flux Pro no `composer.json` | Nunca virou pacote; extrair seria trabalho à parte |

A pasta `Compliance/packages/oceanix` está vazia; o pacote lido é o instalado em `Compliance/vendor/oceanix/platform`.

**Efeito do Flux Pro:** é pago; todo app que instalar o pacote (e o servidor de build) precisaria da licença e da credencial do repositório privado, senão o `composer install` falha. As telas daqui (lista, formulário, texto e botões) cabem no Flux grátis.

## Terceira rodada: grupo 3 por e-mail (2026-12-22)

- Decisão de André: começar com e-mail. Push e `occurred_at` ficam para a etapa posterior.
- Nada na primeira versão pede versão nova do app: a política de privacidade é uma página do servidor (`apps/api/resources/views/marketing/privacy.blade.php`), e o idioma já é gravado pelo servidor.
- `history_events.occurred_at` já existe e aceita nulo; a sincronização não o preenche. A consulta `occurred_at`, senão `created_at`, serve agora e depois.
- Custo da troca: o grupo 3 passa a usar a cota do Resend (envio e respostas) e a fila de aprovação.
