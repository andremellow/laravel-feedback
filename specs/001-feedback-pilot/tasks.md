# Tarefas — Piloto de retorno e conversa

A spec foi liberada para desenvolvimento (22/12/2026, relato de Teo); quem programa é o agente Desenvolvedor Laravel. Commit, push, envios, chaves, DNS, Resend e produção continuam pedindo autorização própria. Cada item entra com os seus testes. A primeira versão é **só e-mail**; os itens da seção I não fazem parte dela.

## 0. Antes de começar

- [x] T001 Aprovar a spec (André mandou seguir; relato de Teo)
- [ ] T002 Confirmar plano e uso atual da conta Resend
- [ ] T003 Spike no ReReminder: Livewire + Flux grátis no Control Center com o layout do pacote e o CSS compilado pelo app, escolha final pendente com André (conferir a licença do Flux) e rota MCP registrada por pacote; se falhar, seguir o plano B do plano

## A. Base do pacote

- [x] T010 `composer.json` (com descoberta automática), provider (carrega rotas e migrações), config, testbench + Pest, Pint, CI local em SQLite e Postgres
- [x] T011 Migrations, models, enums, factories ([data-model](data-model.md))
- [x] T012 Contrato `AudienceProvider`, objetos, validação dos códigos e da descrição dos grupos; app de teste com 10 grupos
- [x] T013 Enum `FeedbackAbility` (routine, support, approve, publish, sending), Gate que nega quando falta, conferência dentro de cada Action; auditoria sem dado pessoal
- [x] T014 Teste de arquitetura próprio do pacote, com as regras do `laravel-standard`

## B. Modelos e envio

- [x] T020 Modelos com versões imutáveis, por idioma (pt e en) e com rodapé editável: criar, editar, publicar (só admin)
- [x] T021 `MailGateway` ([contrato](contracts/mail-gateway.md)) + Resend; teste do desvio (chave de idempotência, 15 s, classificação)
- [x] T022 `RunFirstContact` com simulação, travas, janela em São Paulo, grupos na ordem declarada, contas da mais nova para a mais antiga e grupo sem modelo publicado (critérios 29 e 30)
- [x] T023 `quota_counters`: reserva atômica de dia, conta e mês; testes de corrida em SQLite e Postgres; virada do dia em UTC
- [x] T024 `SendOutbound` (fila `feedback`, claim condicional, rechecagem, resultado, `failed()`, tempos) e `review-stuck`
- [x] T025 Descadastro (GET confirma, POST efetiva, chave própria), cabeçalhos `List-Unsubscribe`, bloqueios
- [x] T026 Testes: duas rotinas juntas, repetição de job, tempo esgotado, processo morto, resultado tardio, 409, 429, conta recriada
- [x] T028 Ligação automática: agendar as três rotinas, ouvir `MessageSent` (só mailer Resend) e nome da fila, cada um desligável no config; testes no app de teste

## C. Recebimento

- [x] T030 Webhook com assinatura, repetição (inclusive simultânea) e eventos de devolução/denúncia
- [x] T031 `FetchInbound`: conversa pelo endereço, remetente, autenticação (só DMARC aprovado; ausente retém), resposta automática, filtro (e-mail, telefone, links, CPF, números longos, histórico citado, assinatura)
- [x] T032 `reconcile-inbound` com paginação e `--days`
- [x] T033 `purge` e `forget`
- [x] T034 Contador de recebidos e alerta de cota (R36)
- [x] T035 Conjunto de respostas de exemplo, sem dados reais, para medir o filtro

## D. Agente e aval

- [x] T040 Tokens próprios: emitir e revogar por comando, hash, validade de 30 dias, dono admin
- [x] T041 `FeedbackServer` e as 7 ferramentas com escopo; descrição do grupo em `list_segments` e `get_conversation`
- [x] T042 `ProposeReply` com validação de texto
- [x] T043 `ApproveReply`: copia o texto, uso único condicional (teste de corrida), 10 min, hash, resposta nova invalida
- [x] T044 Testes de matriz de acesso, vazamento (com nome e ordem escondida), token revogado e aval

## E. Painel

- [ ] T050 Layout próprio, com CSS compilado pelo app (layout do app opcional; escolha final do CSS pendente com André), `pt_BR`, uso no iPhone
- [x] T051 Visão geral, liga/desliga, alerta de cota, validade dos tokens e relatório (R31)
- [x] T052 Modelos, com pré-visualização e teste para mim
- [x] T053 Aprovações e conversas
- [x] T054 Filtro de revisão em Conversas (incertos, sem conversa, retidas)

## F. Fechamento do pacote

- [ ] T060 (pode ficar para depois) Comando `feedback:doctor` (config, chaves presentes, `retry_after`, rotinas)
- [x] T061 README de instalação (lista "Instalar em um app novo" do plano) e operação: agente nunca logado no painel; ROTINA e SUPORTE em agentes, rotinas e cofres separados
- [x] T062 Revisão do especialista PHP/Laravel
- [ ] T063 Commit, repositório no GitHub e tag — **só com pedido de André**

## G. Integração no ReReminder (separada, em ordem)

Só servidor: a primeira versão não pede versão nova do app.

- [ ] T070 Spec no ReReminder apontando para este; ramo único
- [ ] T074 Instalar o pacote (Livewire e Flux vêm junto); publicar o config; `migrate`; conferir o painel
- [ ] T075 Consulta de atividade no domínio History: `occurred_at`, senão `created_at` (hoje, a data da sincronização); conferir se algo cria tarefa sozinho em nome da conta
- [ ] T076 `ReReminderAudienceProvider` e testes dos critérios 1, 2, 16 (idioma), 28 (grupo 3) e das exclusões
- [ ] T078 Conferir que os e-mails do app entram na cota sozinhos; worker escutando `feedback` e agendador rodando em produção
- [ ] T079 `forget` na exclusão de conta; link no menu do Control Center
- [ ] T080 Teste de arquitetura de `App\Domain\Feedback`
- [ ] T081 Política de privacidade (pt e en) para André revisar
- [ ] T082 `composer test`, Pint e `bin/qa` sem mudar journeys existentes

## H. Ativação — cada item pede aprovação

- [ ] T090 DNS e domínio no Resend
- [ ] T091 Chaves e webhook em produção
- [ ] T092 Deploy e teste real com o próprio e-mail de André
- [ ] T093 Medir o filtro e passar uma semana em simulação
- [ ] T094 Dois agentes, um token no cofre de cada um, regra de separação nas instruções, rotinas do OpenBot
- [ ] T095 Ligar o envio (5/dia, depois subir); grupo 3 só depois de o texto dele ser aprovado e publicado

## I. Etapa posterior (NÃO fazer na primeira versão)

Push e hora real da ação. Os números antigos foram mantidos.

- [ ] T027 Pacote: contrato `PushChannel`, `ContactPolicy::Push`, envio e estados, teste com canal falso
- [ ] T071 `occurred_at` opcional na sincronização (app e API, `openapi.yaml`)
- [ ] T072 Aceite do push: dado, endpoint, `openapi.yaml`, chave e convite no app (iOS e Android)
- [ ] T077 `ReReminderPushChannel` (classe nova, prioridade normal) e testes dos critérios 14, 15 e 22, incluindo remoção de token recusado
- [ ] T073 Ler a política atual do Google para push e publicar a versão do app com T071 e T072 (App Store e Google Play) — **pede aprovação**

## Ordem

A → B e C em paralelo → D → E → F → G → H. A seção I fica para depois do piloto de e-mail, quando André pedir.
