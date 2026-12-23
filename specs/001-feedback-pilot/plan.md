# Plano — Piloto de retorno e conversa

Ver [spec](spec.md), [pesquisa](research.md), [dados](data-model.md), [adaptador](contracts/audience-provider.md), [gateway de e-mail](contracts/mail-gateway.md) e [MCP/HTTP](contracts/mcp-and-http.md).

## Arquitetura

```
ReReminder (apps/api)                     laravel-feedback (pacote)
┌─────────────────────────┐   contrato   ┌──────────────────────────────┐
│ ReReminderAudience      │◄─────────────│ regras de envio e travas     │
│ Provider (3 grupos)     │              │ modelos, conversas, aval     │
│ login de admin, Gate    │─────────────►│ painel · MCP · webhook       │
└─────────────────────────┘              └───────┬───────────▲──────────┘
                                          envia  ▼           │ recebe
                                               Resend (subdomínio dedicado)

Agente ── token ROTINA / SUPORTE ──► MCP     André ── sessão web ──► painel (aval)
```

### Base e tecnologia

- **Partir da estrutura do Oceanix SDK** (`oceanix/platform`), sem copiar o domínio dele; do `laravel-tasks`, só rotas configuráveis e Gate que nega quando falta.
- PHP `^8.3` (CI em 8.3 e 8.4, que é o do ReReminder), Laravel 13, Livewire 4, **Flux grátis** (sem Flux Pro), `laravel/mcp` ^1.3, `resend/resend-php` ^1.19.
- Padrão `andremellow/laravel-standard`: componente Livewire → Form object → Action; consultas em Services; Resend atrás de um [Gateway com contrato](contracts/mail-gateway.md) (desvio registrado na spec); enums; Pest (testbench), em SQLite e Postgres.
- Versão por tag Git em repositório privado; em desenvolvimento, repositório `path`. Criar o repositório no GitHub depende de pedido de André.

```
src/
  Contracts/  AudienceProvider, MailGateway
  Data/  Enums/  Models/  Policies/  Services/
  Actions/  RunFirstContact, DispatchOutbound, IngestInbound, ProposeReply,
            ApproveReply, Unsubscribe, ForgetSubject, PublishTemplate, IssueToken
  Gateways/ResendMailGateway
  Jobs/  SendOutbound, FetchInbound
  Mcp/   FeedbackServer, Tools/
  Http/  Controllers (webhook, unsubscribe), Middleware (token)
  Listeners/  CountAppMail
  Livewire/  Console/
config/feedback.php  database/migrations/  routes/  resources/views/  lang/  tests/
```

### Envio

1. `run_first_contact` confere: envio ligado, janela 9h–18h (`America/Sao_Paulo`), teto.
2. Para cada candidato: descadastro, contato já feito, `evaluate`, modelo no idioma da pessoa. Grupos na ordem em que o app os declara; dentro de cada um, da conta mais nova para a mais antiga, sem data de corte. Grupo sem modelo publicado é pulado (`no_template`).
3. Cria conversa e linha `pending` em uma transação curta (chave única decide a corrida).
4. Job `SendOutbound` (fila `queue.name`, padrão `feedback`, `tries=1`, despachado com `afterCommit`): confere de novo `evaluate` e descadastro; transação de *claim* (`pending`→`sending` e reserva de cota no dia e no mês, ver [travas](data-model.md)); se qualquer contador não couber, desfaz tudo e cancela. **Fora** da transação chama o Resend com `Idempotency-Key: fb-{public_code}`; grava o resultado só se a linha ainda estiver `sending`. `failed()` leva `sending` para `needs_review`. Tempos: HTTP 15 s < job 60 s < `retry_after` da fila (90 s no padrão do ReReminder; produção não conferida).
5. `feedback:review-stuck` (a cada 5 min): `sending` há mais de 10 min → `needs_review`; `pending` antigo é reenfileirado (o claim impede dobro) ou cancelado se perdeu a janela.

Envio desligado: passos 1–2 apenas, devolvendo a simulação.

**Grupo 3:** mesmo caminho e mesmas travas dos grupos 1 e 2, com modelo próprio. Recebe resposta, conta na cota do Resend e tem descadastro como os outros. O push é [etapa posterior](#etapa-posterior-push-e-hora-real-da-ação) e entra trocando só o passo de alcance e o de envio.

### Resposta

```mermaid
sequenceDiagram
    participant P as Pessoa
    participant R as Resend
    participant F as Pacote
    participant A as Agente (SUPORTE)
    participant D as André (painel)
    P->>R: responde o e-mail
    R->>F: webhook email.received
    F->>R: busca o conteúdo
    F->>F: casa conversa, filtra, libera ou retém
    A->>F: list / get_conversation
    A->>F: propose_reply (texto)
    D->>F: lê o texto exato e aprova (10 min, uso único)
    F->>F: confere aval, hash e se não chegou resposta nova
    F->>R: envia para o endereço atual da conta
```

`ApproveReply` grava o aval e a linha `pending` na mesma transação, **copiando o texto e o hash** aprovados para a linha; editar o rascunho depois não muda o que sai. O *claim* compara os dois hashes e consome o aval. Se venceu, a linha vira `canceled` e um novo aval a reativa.

**Tela Aprovações** (desvio aceito pelo Principal PHP e Laravel, relato do Desenvolvedor Laravel): a lista não aprova. Cada item abre a conversa, e a aprovação acontece lá, com o histórico à vista.

**Mensagem atrasada** (R39): o número da mensagem é dado no aviso, antes de buscar o conteúdo, então uma mais antiga pode ser lida depois de uma mais nova. Nesse caso `last_inbound_id` não muda e o estado é recalculado. O rascunho proposto e a resposta aprovada ainda `pending` viram `stale`, e o job cancela a linha (`draft_changed`) sem chamar o Resend. `sending` e `sent` não mudam.

**Aviso de resposta que não saiu:** vale para qualquer outra mensagem da pessoa, nova ou atrasada. Se uma resposta já aprovada deixa de sair por causa dela, a conversa mostra um aviso com o texto que não saiu. O aviso some com uma nova proposta ou quando a conversa é encerrada. O texto antigo não volta para aprovação.

### Segurança

| Ameaça | Barreira |
| --- | --- |
| Token ROTINA vazado | Só dispara o modelo publicado para quem já se encaixa, uma vez por conta, na janela e no teto (5/dia no começo) |
| Resposta com ordem escondida leva o agente a disparar envio | Quem lê respostas não tem o token ROTINA: dois agentes, duas rotinas, dois cofres (R37) |
| Spam no subdomínio gasta a cota | Sem barreira no Resend (documentação consultada); contador de recebidos e alerta (R36); desligar recebimento é manual; risco aceito no piloto, com o plano Pro como passo se o alerta disparar |
| Token SUPORTE vazado | Lê só texto filtrado das conversas em aberto; propõe, não envia |
| Token usado em outra rota | Token próprio, fora do Sanctum, com guard próprio e rota fora dos grupos `web` e `api`; guardado como HMAC; validade, revogação, limite e último uso |
| Phishing por texto proposto | Sem links, endereços ou números; aval humano do texto exato |
| Instrução escondida na resposta da pessoa | Marcada como não confiável; sem ferramenta perigosa; aval |
| Terceiro responde fingindo ser a pessoa | Endereço por conversa impossível de adivinhar; remetente diferente ou sem DMARC aprovado fica retido |
| Webhook falso | Assinatura sobre o corpo bruto, janela de 5 min, `svix-id` único |
| XSS no painel | Só texto puro, sempre escapado |
| Vazamento em log | Sem endereço, corpo ou token em log, erro ou auditoria; remover `raw_text` de relatórios de exceção |
| Chave `full_access` do Resend | Só no servidor; envio usa outra chave `sending_access` presa ao domínio |

Fora do alcance do código: navegador ou celular controlado pelo agente nunca deve estar logado no painel; `.env`, banco e Laravel Cloud não devem estar ao alcance do agente. **Hoje o OpenBot roda no computador de André, com acesso a arquivos e terminal**: se esse computador tiver credenciais de produção, a separação depende de regra de operação, não de software.

O link de descadastro é assinado com chave própria (`FEEDBACK_UNSUBSCRIBE_KEY`, HMAC do código da pessoa, sem prazo), para continuar valendo se a chave geral do app (`APP_KEY`) for trocada.

### Autorização

Enum `FeedbackAbility`, conferido **dentro de cada Action** que muda estado (`Gate::authorize()`), não só na rota.

| Permissão | Quem | Ações |
| --- | --- | --- |
| `routine` | token ROTINA | `RunFirstContact` e as consultas de totais, grupos e modelos |
| `support` | token SUPORTE | `ProposeReply` e a leitura de conversas liberadas |
| `approve` | só sessão de admin | `ApproveReply`, recusar rascunho, liberar retida, registrar "parar", encerrar, resolver revisão |
| `publish` | só sessão de admin | criar, editar, publicar modelo, "testar para mim" |
| `sending` | só sessão de admin | ligar e desligar o envio |

Um token só vale enquanto quem o emitiu continuar sendo admin (conferido com `admin_guard` e `admin_gate`). Emitir e revogar token é comando no servidor. Webhook, descadastro e jobs não têm pessoa logada (ver Desvio na spec).

**Lista de tokens** (desvio aceito pelo Principal PHP e Laravel, relato do Desenvolvedor Laravel): `feedback:token-list` mostra todos os tokens, sem páginas, porque um token escondido em outra página poderia deixar de ser revogado. No painel a lista tem páginas. Teste: `tests/Feature/TokensTest.php`.

### Configuração (`config/feedback.php`)

`audience_provider`, `admin_gate`, `admin_guard:web` (guard do app, isto é, o tipo de login usado para reconhecer quem administra; o mesmo de `panel.middleware`), `panel.{enabled,prefix,middleware,layout,stylesheet}` (`layout` nulo = layout do próprio pacote; `stylesheet` = CSS que o app compila: um endereço (URL ou caminho que começa com `/`) ou uma entrada do Vite), `mcp.{enabled,path,per_minute:30}`, `webhook.path`, `unsubscribe.path`, `default_locale`, `from`, `reply_domain`, `timezone`, `caps.{automatic:5,total:40}`, `quota.{daily:100,monthly:3000,app_reserve:40,app_reserve_monthly:1200,count_app_mail:true,mailers:null}` (`daily` nulo em plano sem limite diário; `mailers` nulo = os que usam Resend), `alerts.{inbound_day:20,account_day:60,account_month:1800}`, `queue.{connection,name:feedback}` (`name` nulo = fila padrão do app), `schedule.enabled:true`, `window:[9,18]`, `approval_minutes:10`, `token_days:30`, `reconcile_minutes:30`, `retention`, `resend.{send_key,read_key,webhook_secret,timeout}`, `hash_key`, `unsubscribe_key`.

## Instalar em um app novo

**"Classe do provider + config" não basta.** É o único código com regra própria do app, mas ainda faltam CSS do painel, servidor, Resend, DNS e textos.

**Obrigatório**

1. **Instalar:** `composer require andremellow/laravel-feedback`. Repositório público no GitHub: entrada no `composer.json`, sem credencial de leitura onde o app é montado. Livewire, Flux grátis e `laravel/mcp` vêm junto.
2. **Classe do provider:** segue `AudienceProvider` e declara os grupos, com descrição. O app precisa já guardar os dados de atividade que a regra usa.
3. **Config:** publicar `config/feedback.php`, apontar `audience_provider`, definir `admin_gate` (o app precisa de login web e de admin; sem Gate, tudo é negado), conferir `admin_guard` (padrão `web`; trocar se o admin usa outro login, junto com `panel.middleware`), `from` e `reply_domain`. No ambiente: chaves de envio e de leitura do Resend, segredo do webhook, `hash_key` e `unsubscribe_key`.
4. **CSS do painel** (**pendente: a escolha final é de André**): o pacote não entrega CSS pronto (`dist/`), por causa do conteúdo do Flux. O app compila o CSS com Tailwind, incluindo `@source` para as views do pacote (`vendor/andremellow/laravel-feedback/resources/views`). Pode ser um arquivo só do painel, informado em `panel.stylesheet`, sem mexer no CSS do resto do app.
5. **Exclusão de conta:** chamar `Feedback::forget($subjectId)`. O pacote não sabe como o app apaga uma conta; adivinhar pelo model falharia com exclusão suave ou anonimização.
6. **Migrações:** `php artisan migrate` no deploy. As tabelas vêm do pacote.
7. **Scheduler e worker:** o servidor precisa rodar o agendador (`schedule:run`) e um worker escutando a fila `feedback`. O pacote não liga processos no servidor. O cache padrão precisa ser `database`, `redis`, `memcached` ou `dynamodb` (exigência do `onOneServer`), o mesmo para todos os servidores.
8. **Resend e DNS:** um subdomínio de resposta por app, verificado, com MX e rastreio desligado; webhook apontando para o endereço público (HTTPS) do app. O plano grátis tem 3 domínios. Apps na mesma conta Resend dividem a cota sem ver o uso um do outro (ajustar `quota`), e a chave de leitura enxerga a conta inteira.
9. **Textos no painel:** publicar o modelo de cada grupo que envia, em cada idioma, usar "testar para mim" e ligar o envio.
10. **Quem dispara o primeiro contato:** no desenho atual, uma rotina diária de um agente com o token ROTINA. O pacote não dispara sozinho.
11. **Política de privacidade** do app atualizada (como no R30).

**Opcional** (push não faz parte da primeira versão)

- **Agente SUPORTE:** outro agente, com token próprio. Sem ele, as respostas aparecem no painel, mas o desenho atual não tem tela para escrever uma resposta do zero.
- **Layout do app no painel** (`panel.layout`): aí o `@source` do passo 4 vai no CSS do próprio app, sem arquivo separado.
- **Link do painel** no menu do admin.
- **Nomes amigáveis dos códigos** do app (atributos, motivos): `lang/vendor/feedback/{locale}/panel.php`, chave `codes` (exemplo no README). Um código sem nome aparece como está, com espaço no lugar de `_`.

**O pacote faz sozinho**

| O quê | Como | Desligar ou trocar |
| --- | --- | --- |
| Registrar o provider e carregar as migrações | descoberta de pacotes do Composer | — |
| Rotas do painel, webhook, descadastro e MCP | `loadRoutesFrom` | `panel.enabled`, `mcp.enabled` (webhook e descadastro ficam: o e-mail depende deles) |
| Agendar `reconcile-inbound`, `review-stuck` e `purge` | registra no `Schedule`, com `onOneServer` | `schedule.enabled` |
| Contar na cota os e-mails do app | ouve `MessageSent`, só de mailer Resend (transporte `resend` ou SMTP do Resend), um por destinatário | `quota.count_app_mail`, `quota.mailers` |
| Nome da fila | `feedback` | `queue.name` (nulo usa a fila padrão, e o worker de sempre serve) |

E-mail enviado sem passar pelo Laravel Mail, ou por outro app na mesma conta, não entra na conta. Os e-mails do próprio pacote são contados pelo caminho de envio, sem repetir.

Já provado num Laravel 13 novo (relato do Desenvolvedor Laravel): a rota MCP registrada pelo pacote, o agendamento feito pelo pacote e o painel com o CSS compilado pelo Vite. No ReReminder, o CSS só foi provado no spike, ainda não com o Vite de lá.

## Contrato de API

Não há API REST nova para o agente. Observável: MCP, webhook, descadastro e painel, em [contracts](contracts/mcp-and-http.md). No ReReminder, registrar essas rotas no `openapi.yaml` se o projeto as considerar parte da API.

## Integração no ReReminder (parte separada)

Só depois do pacote pronto, em um único ramo ativo (regra do repositório), com spec próprio no ReReminder apontando para este.

| Item | O que fazer |
| --- | --- |
| Domínio | `app/Domain/Feedback/` com `ReReminderAudienceProvider` e provider do módulo |
| Atividade | Método em Service do domínio History: tarefa criada, dias distintos e última atividade por conta. Ações: `task.created`; `task.status_changed` para concluída; `task.updated` com mudança de `due_at`; `reminder.scheduled/updated/snoozed`. Só `actor_kind=user`. Data = `occurred_at`, senão `created_at`. Na primeira versão a sincronização não manda a hora real, então vale a data da sincronização |
| E-mails do app | Nada a escrever: o pacote ouve `MessageSent`. Conferir que o mailer de produção é o Resend (não conferido) |
| Sinal | `history_since` (data em que o registro entrou em produção) e períodos com falha em config |
| Exclusões | admin, apagada, qualquer participação em empresa ou família |
| Idioma | `Contact::locale` = `users.language`, senão `users.locale` (não usar `AccountLanguage::effective`, que assume inglês quando não há registro). `users.locale` já é gravado por `RememberUserLocale` na primeira chamada autenticada da API; sem captura nova no cadastro. `default_locale = pt` |
| Exclusão de conta | `DeleteAccount` chama `Feedback::forget()` |
| Spike do painel | Antes de tudo: o Control Center é só Blade. Testar Livewire + Flux grátis com o layout do próprio pacote e o CSS compilado pelo Vite do ReReminder (passo 4 de [Instalar](#instalar-em-um-app-novo); escolha final pendente com André), com a entrada informada em `panel.stylesheet`, e conferir lá a rota MCP registrada pelo pacote. **Plano B:** se a rota por pacote não funcionar, o app registra a rota em `routes/ai.php` apontando para o servidor do pacote |
| Painel | Montar em `/control-center/feedback`, Gate `access-control-center`, link no menu; layout do pacote; CSS só do painel, compilado pelo app, sem mexer no CSS do resto |
| Dependências novas | `livewire/livewire` e `livewire/flux`, que vêm junto com o pacote |
| Rotinas do servidor | Nada em `routes/console.php`: o pacote agenda as três. Conferir que o agendador roda em produção |
| Fila | Nada em `config/queue.php`: o nome fica no config do pacote. O worker precisa escutar `feedback`. Confirmar driver, worker e `retry_after` reais em produção (Laravel Cloud, não conferido) |
| Política de privacidade | Texto do R30, nos dois idiomas |
| Rotinas do OpenBot | Dois agentes separados (R37): um só com o token ROTINA, 1x/dia (10h); outro só com o SUPORTE, a cada 30 min. Criados só na ativação, com a regra escrita nas instruções de cada um |

## Integração desktop

Na primeira versão, os apps de celular e de computador **não mudam**: atividade, idioma e exclusão de conta já estão no servidor, e a política de privacidade é uma página do servidor. Não é preciso publicar versão nova em loja nenhuma.

## Etapa posterior: push e hora real da ação

Fora da primeira versão. Ver a [spec](spec.md#etapa-posterior-fora-da-primeira-versão) e o [contrato](contracts/audience-provider.md#etapa-posterior-push).

| Item | O que fazer quando chegar a vez |
| --- | --- |
| Pacote | Contrato `PushChannel`, `ContactPolicy::Push`, `push_channel` no config; no envio, `reach` no lugar da checagem de endereço e `send` no lugar do Resend, fora de transação |
| Aceite do push | Guardar `aceito em` por conta, endpoint para ligar e desligar (no `openapi.yaml`), padrão desligado. No app de celular (`apps/desktop`, versão móvel: iPhone, iPad e Android), chave "Lembretes para voltar ao app" em `settings/reminders` e um convite único com "Ativar" e "Agora não" |
| Envio do push | `ReReminderPushChannel`, classe **nova**: mesma credencial FCM e lista de aparelhos (`PushDeviceService`), com aviso próprio, `android.priority: normal` e sem `time-sensitive` no iOS. O canal de lembretes fica como está. Token recusado é removido. Só `ios` e `android`. No Android, canal de notificação próprio |
| Hora real da ação | `occurred_at` opcional em cada operação de sincronização (app e API, `openapi.yaml`), nunca no futuro. Muda o app de celular e o de computador |
| Lojas | Ler a política do Google para push e publicar a versão nova na App Store e no Google Play |

## Ativação (cada passo é de André ou pedido por André)

1. Subdomínio (ex.: `retorno.rereminderapp.com.br`), verificação no Resend, MX e rastreio desligado.
2. Chaves e segredo do webhook no ambiente; conferir plano, cota e quantos e-mails o app já manda por dia.
3. Publicar política de privacidade.
4. Publicar os dois modelos (grupos 1 e 2; grupo 3, depois de aprovado o texto); "testar para mim"; responder o e-mail de teste e ver chegar.
5. Medir o filtro com respostas de exemplo (sem dados reais).
6. Uma semana em simulação (envio desligado), conferindo quem entraria, por contagem.
7. Emitir os dois tokens, um no cofre de cada agente, e conferir que o de SUPORTE não vê o outro.
8. Ligar o envio com teto baixo (5/dia) e subir.

Voltar atrás: desligar o envio e revogar os tokens; o recebimento continua guardando respostas. Em caso de spam, desligar também o recebimento no Resend ou retirar o MX do subdomínio.

## Portões de verificação

- Pest do pacote em SQLite e Postgres. Corridas (as reais em Postgres): duas rotinas, dois consumos do mesmo aval, contadores do dia, da conta e do mês, dois webhooks com o mesmo `svix-id`.
- Falhas: resultado tardio depois de `needs_review`, `failed()` do job, processo que morre.
- Fronteiras: virada do dia (21h em São Paulo = 00h UTC); autenticação ausente ou reprovada; grupo 3 aos 13 e 14 dias, sem segundo contato para quem já recebeu, e grupo sem modelo publicado; `forget` seguido de conta nova no mesmo e-mail.
- Arquitetura: teste próprio para `Andremellow\Feedback` com as regras do `laravel-standard` (o teste padrão só olha `App`), e outro para `App\Domain\Feedback` no ReReminder. Pint.
- Matriz de acesso (sem token, ROTINA, SUPORTE, Sanctum comum, sessão admin, sessão comum) contra cada ferramenta e rota.
- Teste de vazamento: plantar e-mail e nome, incluir ordem escondida numa resposta, chamar tudo, procurar nas saídas e logs.
- Desligar o envio volta à simulação; revogar token recusa na hora.
- App de teste com 10 grupos (workbench), só com provider e config: rotinas aparecem no agendador, `MessageSent` de mailer Resend soma, os desligamentos do config funcionam e a descrição sai no MCP.
- No ReReminder: `composer test` das duas apps, Pint, `bin/qa`, sem alterar journeys existentes.
- Revisão do especialista PHP/Laravel antes do merge.
