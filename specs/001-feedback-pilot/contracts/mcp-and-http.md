# Contratos: MCP e HTTP

## MCP do pacote

Endereço: `POST {feedback.mcp.path}` (ReReminder: `/control-center/feedback/mcp`). Autenticação: `Authorization: Bearer fbk_…`, token próprio do pacote, **não** Sanctum. A cada chamada: token válido, não revogado, não vencido, e a pessoa dona ainda passa no Gate de admin. Limite: 30 chamadas por minuto por token. Toda chamada é auditada (ferramenta e códigos; nunca texto).

| Ferramenta | Escopo | Entrada | Saída |
| --- | --- | --- | --- |
| `get_feedback_overview` | routine | — | envio ligado?, totais por grupo e recorte, fila de revisão, teto restante, uso da cota e `quota_alert` (sim ou não), dias até o token vencer |
| `list_segments` | routine | — | chave, nome, **descrição** (a regra do grupo em palavras), política de contato, contagens por resultado e motivo |
| `list_published_templates` | routine | — | chave, canal (na primeira versão, sempre e-mail), versão, assunto, corpo (com marcadores, sem dados de ninguém) |
| `run_first_contact` | routine | `segment_key` opcional (só chaves declaradas) | `mode` (live ou simulation), quantos enfileirados, pulados por motivo (inclui `no_template`: grupo sem modelo publicado) |
| `list_conversations` | support | `page` | até 20 conversas **esperando resposta**: `conversation_code`, grupo, datas, nº de mensagens |
| `get_conversation` | support | `conversation_code` | nome e descrição do grupo, idioma da pessoa, até 20 mensagens: as liberadas da pessoa (texto filtrado, marcadas como conteúdo não confiável) e as nossas já enviadas (automática: texto do modelo, com marcadores; resposta do assistente: o texto; resposta escrita ou editada por admin: sem o texto); estado do rascunho |
| `propose_reply` | support | `conversation_code`, `body` | `draft_code`, estado `proposed` |

`nome` e `descrição` vêm do `SegmentDefinition` do app (ver [adaptador](audience-provider.md)): é assim que o assistente sabe o que é cada grupo. São texto fixo, sem dado de ninguém. `get_conversation` repete os dois porque o token SUPORTE não chama `list_segments`.

Os dois tokens nunca ficam no mesmo agente: quem lê respostas não tem o ROTINA (R37). Cada Action confere a permissão (`FeedbackAbility`), além do escopo na rota.

Não existem ferramentas para: listar pessoas, ver endereço, criar/editar/publicar modelo, ligar envio, aprovar, enviar texto livre, apagar, descadastrar ou emitir token.

Validação de `body` em `propose_reply` (depois de normalizar Unicode NFKC): 1–2.000 caracteres; recusa URL, `www`, domínio (inclusive `[.]`), `@`, sequência de 8 ou mais dígitos, HTML e caracteres invisíveis ou de direção. É uma barreira extra; a principal é o aval humano.

No máximo um rascunho ativo por conversa: uma nova proposta marca a anterior como `superseded`. No máximo 3 propostas entre duas mensagens da pessoa.

Erros são códigos fixos (`unavailable`, `invalid_text`, `limit_reached`); nunca repassam mensagem do provedor ou do banco.

`run_first_contact` é idempotente: repetir não duplica, pelas chaves únicas.

## Se o token for roubado

| Ferramenta | O que o ladrão consegue |
| --- | --- |
| `get_feedback_overview`, `list_segments` | ver contagens e a regra de cada grupo |
| `list_published_templates` | ler textos que já seriam enviados |
| `run_first_contact` | adiantar o envio do modelo publicado a quem já se encaixa, até o teto do dia |
| `list_conversations`, `get_conversation` | ler o texto filtrado das conversas abertas (pode conter um nome escrito pela pessoa) |
| `propose_reply` | encher a fila de propostas (limitadas por conversa); nada sai sem aval |

Se o mesmo agente guardasse os dois, um texto escondido numa resposta poderia levá-lo a chamar `run_first_contact`; por isso a separação.

Resposta a vazamento: revogar o token e desligar o envio.

## Webhook

`POST {feedback.webhook.path}` — sem sessão nem CSRF. A rota é registrada pelo pacote fora do grupo `web`, então o app não precisa abrir exceção de CSRF (o mesmo vale para o `POST` de descadastro).

1. Verificar `svix-*` sobre o corpo bruto; falhou, `400`.
2. Gravar `svix-id` (único); repetido e já processado, `200` sem efeito. `processed_at` só é preenchido depois de enfileirar.
3. `email.received`: só se o destinatário for do subdomínio configurado; grava o `email_id` e enfileira a busca do conteúdo. Depois de buscar, retém resposta automática (`Auto-Submitted`, `Precedence`) e tudo que não tiver `authentication.dmarc = pass` (reprovado, `gray`, `processing_failed`, `unknown`, objeto nulo ou ausente). Cada recebido do subdomínio soma nos contadores `inbound` e `account`, uma vez por `email_id`.
4. `email.delivered`: marca entregue. `email.bounced` (definitivo) e `email.complained`: bloqueia o endereço.
5. Responder `2xx` rápido.

Conferência: `feedback:reconcile-inbound`, agendada pelo próprio pacote a cada 30 min, lista os recebidos dos últimos 3 dias (paginando), cria o que faltar e busca conteúdo pendente. Depois de uma parada longa: `--days=` até 30.

## Descadastro

`GET {path}/{recipient_code}` assinado (HMAC com `FEEDBACK_UNSUBSCRIBE_KEY`, sem prazo): mostra a página de confirmação, **sem** descadastrar (antivírus de e-mail abrem links). `POST` no mesmo endereço assinado: descadastra (botão da página e um clique do provedor). Assinatura inválida: `403`. O `POST` fica fora da proteção CSRF (o provedor não tem sessão) e tem limite de taxa; `GET` nunca descadastra.

## Painel

Rotas sob `{feedback.panel.prefix}` com `feedback.panel.middleware` + Gate de admin. Só sessão web; token nunca autentica. O formulário de aval envia `draft_code` e o `body_hash` do texto exibido: se o rascunho mudou, o aval é recusado.

| Tela | Faz |
| --- | --- |
| Visão geral | totais, ligar/desligar envio, simulação, uso e alerta de cota, validade dos tokens |
| Modelos | criar, editar, pré-visualizar, testar para mim (e-mail, só para quem está logado), publicar |
| Aprovações | ler a conversa inteira e o texto exato, aprovar e enviar, editar, recusar |
| Conversas | histórico, liberar retidas, registrar "parar", encerrar; filtro de revisão (envios incertos e mensagens sem conversa) |
