# Pendências — passagem para o próximo agente

Escrito em 23/12/2026 pelo Principal PHP e Laravel, a pedido do André. A lista oficial continua em [tasks.md](tasks.md); este arquivo junta o que falta e o que é preciso saber para começar. Detalhes em [spec](spec.md) e [plano](plan.md).

## Onde está o código e qual é o branch

| Projeto | Pasta | Branch |
| --- | --- | --- |
| Pacote | `/Users/andrepiresdemello/Code/laravel-feedback` | `master`, **sem nenhum commit** e sem repositório remoto. Tudo existe só no disco |
| ReReminder | `/Users/andrepiresdemello/Code/rereminder` | **Ainda não há branch para a integração** |

- No pacote, trabalhar direto na pasta. Não há branch para baixar, e sem commit não dá para criar worktree (cópia paralela do repositório).
- O Principal PHP e Laravel só revisa e não tem branch próprio.
- No ReReminder, a pasta está hoje em `feat/windows-release` (1 commit à frente do `origin/main` local), com arquivos fora do git em `marketing/` e `specs/032-native-qa-suite/`. O `AGENTS.md` de lá pede um só branch ativo, sem worktrees, criado a partir do `origin/main` atualizado. **Confirmar com o André que aquele trabalho terminou antes de trocar de branch.**
- Não deixar dois agentes editando a mesma pasta ao mesmo tempo.

## Como está

- Pacote escrito e revisado (T010 a T062, menos o que está abaixo). As correções da revisão final foram aplicadas.
- Em 23/12, numa cópia: 736 testes passaram em SQLite e o Pint (formatador) passou.
- PostgreSQL: o Principal não consegue rodar. O último número informado pelo Desenvolvedor Laravel (729) é de antes das últimas mudanças.

## 1. Depende do André (o agente não decide)

- [ ] CSS do painel e licença do Flux: escolha final (T003, T050)
- [ ] Confirmar plano e uso atual da conta Resend (T002)
- [ ] Confirmar o nome do pacote, ainda marcado como provisório no `AGENTS.md`
- [ ] Pedir o commit, o repositório no GitHub e a tag (T063)

## 2. Falta testar no pacote

- [ ] `composer test:pgsql` com o código atual (apaga todas as tabelas: usar banco descartável)
- [ ] Telas num navegador, incluindo a paginação e o aviso de resposta que não saiu
- [ ] Modo escuro e iPhone físico (T050)

## 3. Integração no ReReminder (T070 a T082)

Só servidor, em `apps/api`. Tabela completa em [plan.md](plan.md), "Integração no ReReminder". Nesta ordem:

- [ ] T070 Spec no ReReminder apontando para este; um só branch
- [ ] T074 Instalar o pacote, publicar o config, `migrate`, conferir o painel
- [ ] T075 Consulta de atividade no domínio History (`occurred_at`, senão `created_at`); conferir se algo cria tarefa sozinho em nome da conta
- [ ] T076 `ReReminderAudienceProvider` e testes dos critérios 1, 2, 16 (idioma), 28 (grupo 3) e das exclusões
- [ ] T078 E-mails do app entrando na cota; worker na fila `feedback` e agendador rodando em produção
- [ ] T079 `Feedback::forget()` na exclusão de conta; link no menu do Control Center
- [ ] T080 Teste de arquitetura de `App\Domain\Feedback`
- [ ] T081 Política de privacidade (pt e en) para o André revisar
- [ ] T082 `composer test`, Pint e `bin/qa` sem mudar journeys (testes de ponta a ponta) existentes

Atenção:

- O pacote ainda não está no GitHub. Para desenvolver, usar no `composer.json` um repositório `path` com `"options": {"symlink": false}`; com link simbólico o CSS do painel não compila (ver README, passo 4).
- Esse caminho local não existe no CI nem em produção. A integração pode começar, mas **não pode ser publicada antes do T063**, quando o pacote estiver no GitHub público (sem credencial de leitura no ambiente de build).
- `apps/api` já tem Laravel 13 e `resend/resend-php`; Livewire e Flux entram junto com o pacote.

## 4. Ativação (cada item pede aprovação do André)

- [ ] T090 DNS e domínio no Resend
- [ ] T091 Chaves e webhook em produção
- [ ] T092 Deploy e teste real com o e-mail do André (conferir também `route:cache`)
- [ ] T093 Medir o filtro e passar uma semana em simulação
- [ ] T094 Dois agentes, um token no cofre de cada um, regra de separação nas instruções e rotinas do OpenBot
- [ ] T095 Ligar o envio (5 por dia, depois subir); grupo 3 só depois de o texto ser aprovado e publicado

## Pode ficar para depois

- [ ] T060 Comando `feedback:doctor`
- [ ] `README.md:13` cita a pasta `specs/`, que não vai na instalação

**Não fazer agora** (etapa posterior, seção I do tasks.md): push e hora real da ação (T027, T071, T072, T077, T073).

## Regras para quem pegar

- Commit, push, envio de e-mail, chaves, tokens, DNS, Resend e produção só com pedido do André.
- O agente nunca entra no painel de administração.
- Código segue `andremellow/laravel-standard`. Specs em português; código e telas em inglês, com `pt_BR`.
- Revisão do Principal PHP e Laravel antes do merge.
