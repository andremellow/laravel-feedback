# Spec 001 — Piloto de retorno e conversa (laravel-feedback)

Status: **aprovada para desenvolvimento** (André mandou seguir em 22/12/2026, conforme relato de Teo). Em desenvolvimento (ver [tasks.md](tasks.md)); quem programa é o agente Desenvolvedor Laravel. Continuam pedindo autorização própria: commit, push, GitHub, envios, tokens ou chaves, DNS, Resend e produção. O texto do e-mail do grupo 3 ainda é **proposta**. A primeira versão é **só e-mail**.

## Objetivo

Falar, por e-mail, com quem parou: quem se cadastrou e não engrenou e quem usava e sumiu, guardando as respostas e respondendo com apoio de um agente. Tudo sem que o agente veja quem são as pessoas.

Entrega em duas partes:

1. **Pacote** `andremellow/laravel-feedback`: separado dos apps, instalado por versão, com telas próprias.
2. **Integração no ReReminder**: o adaptador que diz quem entra em cada grupo, a configuração e as telas dentro do Control Center (o painel de administração que já existe).

## Valor

O ReReminder está com propaganda em português e há gente que se cadastra e não cria tarefa (em 21/12: 3 contas novas, 1 concluiu ou pulou a configuração inicial, segundo o relatório agregado). A resposta de quem travou diz o que consertar. Meta de referência: cerca de 300 cadastros no primeiro mês (não é limite de envio).

## Palavras usadas

| Palavra | O que é |
| --- | --- |
| Grupo | Conjunto de contas que o app declara, com uma regra de entrada |
| Modelo | Texto de e-mail escrito e publicado por quem administra |
| Push | Aviso que aparece na tela do celular (fica para a etapa posterior) |
| Conversa | O e-mail enviado, as respostas e o que foi respondido |
| MCP | A "tomada" por onde o agente usa ferramentas do sistema |
| Token | Chave que o agente usa nessa tomada, com escopo (o que pode fazer) |
| Aval | Confirmação humana, no painel, para um texto específico sair |
| Adaptador | A parte que cada app escreve para o pacote consultar os seus grupos |

## Quem usa

| Quem | O que faz |
| --- | --- |
| Quem administra (André) | Escreve e publica modelos, liga o envio, aprova respostas, vê conversas e totais. Entra com o login de admin que já existe |
| Agente, chave **ROTINA** | Vê totais, grupos e modelos publicados; dispara o primeiro e-mail aprovado |
| Agente, chave **SUPORTE** | Lê respostas liberadas e propõe texto |
| Pessoa usuária | Recebe o e-mail, responde direto, pode se descadastrar |

## Grupos do ReReminder

Atividade = **criar, concluir ou reagendar** tarefa, feito pela própria conta (inclui reagendar um lembrete e ações feitas pelo assistente de IA que a pessoa conectou). Sincronização em segundo plano e alerta entregue não contam. Os dias são contados no fuso `America/Sao_Paulo`.

| # | Grupo | Entra quando | Contato no piloto |
| --- | --- | --- | --- |
| 1 | Cadastrou e não criou tarefa | 48 h desde o cadastro, nenhuma tarefa criada (nem apagada) e nenhuma outra atividade | E-mail "como foi começar". Relatório separa quem "concluiu ou pulou" a configuração inicial (juntos: o app grava os dois igual) de quem não passou por ela |
| 2 | Experimentou e não voltou | Criou ao menos 1 tarefa, atividade em menos de 3 dias distintos, 7 dias sem atividade | Mesmo e-mail, resultado analisado à parte |
| 3 | Usava e parou | Atividade em 3 ou mais dias distintos, 14 dias sem voltar | E-mail com texto próprio |

Os grupos não se sobrepõem. Contas já cadastradas quando o envio for ligado **entram, sem limite de idade**, se ainda se encaixarem (decidido em 22/12/2026); por isso nenhum grupo tem prazo máximo (no grupo 3 isso é um padrão adotado, que André pode mudar). O envio começa pelas contas mais novas e anda no ritmo do teto. Quem já recebeu o e-mail dos grupos 1 ou 2 não recebe o do grupo 3.

**Só relatório, nunca contato**, quando o sinal é incompleto ou a conta não é público do piloto:

- conta criada antes do início do registro de histórico em produção, ou período marcado com falha no registro;
- conta que participa de empresa ou família, convidada ou criadora (usa o app de outro jeito);
- conta de administração ou apagada;

Limites conhecidos: a data de uma atividade é a da **sincronização** (quando o app a entrega ao servidor), não a da ação. Mandar a hora real pede versão nova do app e ficou para a etapa posterior. Efeitos:

- o que foi feito sem internet parece mais recente: a pessoa é contatada mais tarde, ou não é;
- vários dias de uso sem internet, sincronizados de uma vez, contam como um dia só: alguém que seria do grupo 3 pode cair no grupo 2 e receber "Como foi começar";
- no relatório, algo feito antes do contato e sincronizado depois conta como volta.

Ações de um assistente de IA ou rotina que a pessoa conectou contam como atividade, mesmo sem pedido dela na hora: o efeito é contatar menos gente. Criar lista ou área não conta.

## Idioma

Cada contato sai no idioma da pessoa, em português ou inglês (os dois que o app tem): vale o idioma escolhido na conta; se estiver em "seguir o aparelho", vale o último idioma que o app enviou. Sem nenhum registro, vai em português (a propaganda é em português).

O ReReminder já guarda os dois dados. O idioma do aparelho é gravado na primeira chamada que o app faz ao servidor depois do login (já funciona hoje). O cadastro em si não grava, porque o login passa pelo WorkOS (o serviço de login), e não vamos mudar isso no piloto. Quem só usa pela web e não escolheu idioma fica sem registro e recebe português.

## E-mails automáticos

Valem para os três grupos:

- Tom pessoal de André, que criou o app. **Nunca** dizer que vimos que a pessoa não usou.
- A pessoa responde direto. Não mudar de canal (WhatsApp, telefone) sem autorização dela.

### Grupos 1 e 2

- Assunto: **Como foi começar com o ReReminder?**
- Pergunta: **Como foi começar? Teve algo confuso ou que você esperava encontrar?**

Rascunho para André editar antes de publicar:

> Oi!
>
> Aqui é André, que criou o ReReminder.
>
> Como foi começar? Teve algo confuso ou que você esperava encontrar?
>
> É só responder este e-mail. Eu leio.
>
> André
>
> _Não precisamos de nenhum dado pessoal seu. Se quiser deixar um telefone, por exemplo, faça isso só se estiver confortável que alguém da nossa equipe veja. Um assistente de IA ajuda a preparar as respostas e não vê o seu endereço de e-mail._
>
> _Não quer receber e-mails assim? [Descadastrar]_

Versão em inglês (assunto **How was getting started with ReReminder?**):

> Hi!
>
> This is André, I made ReReminder.
>
> How was getting started? Was anything confusing, or did you expect to find something that wasn't there?
>
> Just reply to this email. I read it.
>
> André
>
> _We don't need any personal details from you. If you want to leave a phone number, for example, only do so if you're comfortable with someone on our team seeing it. An AI assistant helps prepare replies and never sees your email address._
>
> _Don't want emails like this? [Unsubscribe]_

O aviso do rodapé faz parte do modelo e pode ser editado. Ele não promete que a equipe não vê o e-mail: quem administra vê o endereço e o texto inteiro no painel. Quem não vê o endereço é o assistente.

A saudação não usa o nome da conta por padrão (nome digitado pela pessoa pode vir errado ou estranho).

### Grupo 3 (usava e parou)

"Como foi começar" não serve para quem já usava, então o grupo 3 tem modelo próprio. **Proposta NÃO aprovada** de assunto e pergunta; o resto repete o modelo dos grupos 1 e 2 e também é rascunho.

Assunto: **Como está sendo usar o ReReminder?**

> Oi!
>
> Aqui é André, que criou o ReReminder.
>
> Teve algo que atrapalhou ou que você esperava encontrar?
>
> É só responder este e-mail. Eu leio.
>
> André
>
> _(mesmo aviso de privacidade e link de descadastro dos grupos 1 e 2)_

Em inglês, assunto **How has it been using ReReminder?**

> Hi!
>
> This is André, I made ReReminder.
>
> Did anything get in your way, or did you expect to find something that wasn't there?
>
> Just reply to this email. I read it.
>
> André
>
> _(same privacy note and unsubscribe link as groups 1 and 2)_

## Requisitos

### Grupos e adaptador

- R1. Cada app declara os seus grupos (3 no ReReminder; outro app pode ter 10). O pacote lista e consulta qualquer quantidade sem mudar de código.
- R2. Para cada grupo o adaptador informa: quem é candidato, se ainda se encaixa, se o sinal está completo, o contato (buscado só na hora de usar) e os recortes do relatório.
- R3. A regra é conferida de novo imediatamente antes de cada envio.

### Modelos

- R4. Quem administra cria, edita, visualiza e publica modelos no painel. Publicar cria uma versão que não muda mais.
- R5. Nenhum token cria, edita ou publica modelo.
- R6. Há um "enviar teste para mim", só para o e-mail de quem está logado no painel.
- R38. Cada grupo que envia aponta um modelo (os grupos 1 e 2 compartilham um; o 3 tem o seu). Grupo sem modelo publicado não envia nada, e a rotina informa o motivo.

### Envio automático

- R7. O envio começa **desligado**. Enquanto desligado, a rotina só devolve a simulação ("quantos receberiam").
- R8. Novas pessoas elegíveis são avaliadas 1 vez por dia.
- R9. No piloto, **um único contato automático por conta**, para sempre, qualquer que seja o grupo ou a versão do modelo. Trava por chave única no banco, também por endereço, para conta apagada e recriada não receber de novo.
- R10. Teto diário configurável: começa em **5 automáticos** e sobe até 25; 40 envios do pacote no total; os três grupos dividem o mesmo teto. Janela de envio das 9h às 18h no fuso `America/Sao_Paulo`; a cota é contada em UTC, como o Resend faz. O pacote também conta os e-mails do próprio app e os recebidos, porque o Resend soma tudo, e para os contatos automáticos antes de comer a reserva dos lembretes (proposta: 40 dos 100 diários e 1.200 dos 3.000 mensais do plano grátis). A vaga é reservada no banco de forma atômica (duas rotinas juntas não passam do limite), no dia e no mês.
- R11. Falha incerta no envio (sem saber se saiu) vai para **revisão**, sem reenvio automático.
- R12. Todo e-mail usa o Resend.

### Respostas e conversa

- R13. Respostas entram pelo recebimento do Resend em um **subdomínio dedicado**, com aviso imediato (webhook) e conferência a cada 30 minutos (intervalo configurável).
- R14. Cada conversa tem um endereço de resposta próprio e impossível de adivinhar.
- R15. Fica só no painel a resposta de remetente diferente, sem conversa conhecida, automática ou que não passe na autenticação do e-mail (SPF, DKIM, DMARC: as provas de que o remetente é quem diz). Só é liberada com DMARC aprovado; reprovado, inconclusivo, vazio ou ausente retém.
- R16. O painel mostra o texto puro e inteiro, inclusive o que a pessoa decidiu compartilhar (um telefone, por exemplo), para a equipe dar suporte. O assistente recebe o texto sem esses dados. Anexos não são baixados (só aparece "há anexo"). HTML recebido nunca é exibido.
- R17. O e-mail de resposta vai **sempre** para o endereço atual da conta, nunca para um endereço lido do e-mail recebido.
- R36. O painel mostra um alerta de cota quando chegam 20 ou mais e-mails no dia, ou quando a conta passa de 60 no dia ou 1.800 no mês (números propostos), quando o Resend recusa um envio por cota estourada (do dia ou do mês), ou quando o provedor recusou a nossa chave ou o domínio. O resumo que a ROTINA lê traz o mesmo alerta, só como sim ou não e contagens, para André ficar sabendo sem abrir o painel.

### Agente e aval

- R18. O acesso do agente é por um **MCP administrativo**, sem API solta, com dois tokens de escopos separados, prazo de validade e revogação. Token de quem perde o acesso de admin para de funcionar na hora. Esses tokens não entram em nenhuma outra rota do app.
- R19. ROTINA: totais, grupos, modelos publicados, disparar o primeiro e-mail aprovado. O disparo não recebe destinatário nem texto.
- R20. SUPORTE: listar conversas que esperam resposta, ler o texto liberado, propor texto livre. A resposta é liberada ao agente assim que chega, já filtrada, sem esperar a administração (decidido em 22/12/2026); as suspeitas ficam retidas no painel.
- R37. Quem lê respostas não dispara envio. ROTINA e SUPORTE são dois agentes separados, com rotinas e cofres separados: o que lê respostas não tem o token ROTINA, a rotina das 10h não lê conversas, e um não aceita pedido de envio nem repassa texto de conversa ao outro. O servidor separa os escopos; a separação dos cofres é regra de operação, conferida na ativação.
- R21. Proposta de texto: texto puro, até 2.000 caracteres, **sem links, e-mails, telefones ou anexos**. Assunto e destinatário são do sistema.
- R22. Depois que a pessoa responde, texto livre é permitido, mas **cada mensagem** precisa de aval no painel (funciona no iPhone).
- R23. O aval vale uma vez, para aquele texto naquela conversa, e expira em 10 minutos. Editar o texto, ou chegar resposta nova da pessoa, exige novo aval.
- R24. Aprovação nunca por token.
- R39. Mensagem antiga que chega atrasada (registrada antes da última recebida, mas lida depois) entra no histórico sem virar a última. Conversa já respondida, encerrada ou com pedido de parar não é reaberta nem volta à fila. Se houver rascunho, ou resposta aprovada ainda não enviada, ele deixa de valer, a resposta não sai e a conversa segue esperando por nós. O que já está em envio ou enviado não muda. Uma atrasada suspeita fica retida para revisão, como no R15. Quando uma resposta já aprovada deixa de sair por causa de outra mensagem da pessoa (atrasada ou nova), a conversa mostra um aviso com o texto que não saiu, até haver nova proposta ou a conversa ser encerrada; o texto antigo não volta para aprovação.

### Descadastro, retenção e LGPD

- R25. Todo e-mail automático tem link de descadastro e o descadastro de um clique dos provedores de e-mail. Vale para sempre para aquele endereço.
- R26. Devolução definitiva ou denúncia de spam bloqueia novos envios.
- R27. Pedido de parar escrito na resposta pode ser registrado por quem administra com um clique.
- R28. Prazos propostos: conteúdo bruto recebido, 30 dias; texto filtrado e mensagens enviadas, 180 dias; registro sem conteúdo (quando, para qual código, finalidade), enquanto a conta existir; bloqueio de descadastro (só uma impressão digital do endereço), sem prazo.
- R29. Apagar a conta apaga o conteúdo das conversas na hora.
- R30. Antes do primeiro envio real, a política de privacidade do ReReminder precisa dizer: que podemos escrever pedindo retorno, que as respostas são guardadas e por quanto tempo, que um assistente de IA (e o provedor do modelo) lê o texto filtrado para sugerir respostas, e que o Resend guarda os e-mails por até 30 dias. Hoje ela não diz isso. Não é parecer jurídico.

### Relatório

- R31. Por grupo (e, no grupo 1, por "concluiu ou pulou a configuração inicial" ou "não passou"): elegíveis, só relatório e o motivo, contatados, entregues, devolvidos, responderam, descadastraram e voltaram em até 7 dias depois do contato. "Voltar" é criar tarefa nos grupos 1 e 2; no grupo 3, criar, concluir ou reagendar.

## Desvio do padrão da casa

- **E-mail por Gateway.** O `andremellow/laravel-standard` pede que e-mail saia por Mailable ou Notification em um mailer nomeado. Aqui ele sai por um Gateway próprio que chama a API do Resend. Motivo: o envio padrão do Laravel não manda a chave contra duplicidade (`Idempotency-Key`), não limita o tempo de espera e não separa "recusado" de "não sei se saiu". Um teste prende isso: a chamada leva a chave e o tempo limite de 15 s, e cada tipo de resposta vira o resultado certo.
- **Ações sem pessoa logada.** Webhook, descadastro e filas não têm quem passar no Gate. A proteção é a assinatura (do Resend ou do link) e o próprio código interno; as demais ações que mudam dados conferem a permissão.

## Critérios de aceite

1. Conta de 47 h sem tarefa não entra no grupo 1; de 49 h entra.
2. Conta que criou tarefa entre a avaliação e o envio não recebe.
3. Duas rotinas simultâneas, uma repetição ou uma versão nova do modelo não geram segundo e-mail.
4. Com o envio desligado, nada sai e a rotina devolve a simulação.
5. Nenhuma resposta do MCP, nem erro, contém e-mail, nome ou id de usuário vindos do sistema (teste com dados plantados). O que a pessoa escreveu na resposta passa pelo filtro, que não garante retirar nomes.
6. Token ROTINA não lê respostas nem propõe texto; token SUPORTE não dispara envio; nenhum dos dois aprova, edita modelo ou acessa outras rotas do app. O agente que lê respostas não guarda o token ROTINA.
7. Aval vencido, reutilizado, de outro texto ou anterior a uma resposta nova é recusado.
8. Proposta com link ou e-mail é recusada.
9. Aviso do Resend com assinatura inválida é recusado; o mesmo aviso repetido grava uma vez só.
10. Resposta perdida pelo webhook aparece na conferência seguinte.
11. Envio com tempo esgotado fica em revisão e não sai de novo sozinho.
12. Quem se descadastrou não recebe mais nada automático, mesmo com conta nova no mesmo endereço.
13. Um segundo app de teste com 10 grupos funciona sem alterar o pacote.
14. Movido para a etapa posterior (push).
15. Movido para a etapa posterior (push).
16. Conta em inglês recebe o modelo em inglês; a escolha da conta vence o idioma do aparelho.
17. Duas transações disputando a última vaga da cota (dia, conta ou mês): só uma passa, em SQLite e Postgres.
18. Resposta com autenticação ausente, vazia ou sem DMARC aprovado fica retida.
19. Resultado atrasado do Resend depois da revisão não muda a linha; job que falha ou processo que morre leva a linha para revisão.
20. Dois avisos simultâneos do Resend com o mesmo identificador gravam uma vez.
21. Às 21h de São Paulo a cota (UTC) já é do dia seguinte, e a janela de envio segue o horário de São Paulo.
22. Movido para a etapa posterior (push).
23. Resposta com nome ou ordem escondida no texto: nenhuma saída do MCP traz dado vindo do sistema, e nada sai sem aval.
24. Desligar o envio volta à simulação; token revogado é recusado na hora.
25. Conta apagada e recriada no mesmo e-mail não recebe nada.
26. Passado o limite do R36, o painel e o resumo da ROTINA mostram o alerta.
27. Conta antiga que ainda se encaixa em um grupo entra, da mais nova para a mais antiga; conta anterior ao registro de atividade fica só no relatório.
28. Conta com 3 dias de atividade e 14 dias parada recebe o e-mail do grupo 3, nunca o "Como foi começar"; com 13 dias, não recebe.
29. Quem já recebeu o e-mail do grupo 1 ou 2 não recebe o do grupo 3.
30. Grupo sem modelo publicado não envia nada e a rotina informa o motivo.
31. Mensagem antiga que chega atrasada: em conversa já respondida ou encerrada, só entra no histórico; com rascunho ou resposta aprovada ainda não enviada, esse texto não sai e a conversa continua esperando por nós.

## Etapa posterior (fora da primeira versão)

A primeira versão é só e-mail (decidido em 22/12/2026). O que já estava definido fica registrado para entrar depois sem reescrever o que existir.

### Push para o grupo 3

- Vai para **iOS (iPhone e iPad) e Android** (decidido em 22/12/2026).
- R32. Sem aceite explícito no app, não há push. O aceite começa desligado e pode ser desligado a qualquer momento. A Apple exige isso para push promocional; do lado do Google, ler a política antes de publicar.
- R33. Prioridade normal, nunca "urgente" (`time-sensitive`) nem `high`; tocar nele abre o app.
- R34. Continua um contato automático por conta, somando os canais: quem já recebeu e-mail não recebe push.
- R35. Push não tem resposta nem conversa. Envio incerto vai para revisão, sem repetição.
- Critérios que voltam junto: conta sem aceite não recebe e aparece como "sem aceite" (14); sai o texto do modelo publicado e não repete após falha incerta (15); só iOS e Android (22).
- Texto proposto, não aprovado: título **ReReminder**, mensagem **Tem algo que você quer lembrar esta semana?** / **Anything you want to remember this week?**
- Pede versão nova do app nas duas lojas. Na hora, decidir se o push substitui o e-mail do grupo 3 ou só alcança quem ainda não recebeu nada.

### Hora real da ação (`occurred_at`)

O app passa a mandar a hora em que a ação aconteceu. Pede versão nova do app de celular e do de computador. O histórico do ReReminder já tem o campo, e a consulta de atividade já o usa quando existir.

## Fora do escopo do piloto

- SMS, WhatsApp e telefone. Push e hora real da ação (etapa posterior, acima).
- Sequência de vários e-mails ou campanhas. O spec 021 do ReReminder prevê uma série pós-cadastro, ainda não feita: quando vier, precisa respeitar o mesmo descadastro e não se sobrepor a este contato.
- Editor visual de e-mail, anexos, teste A/B, rastreio de abertura e de clique (manter desligados).
- Aprovação por OD Key (ideia futura).
- Gmail como caixa de recebimento (alternativa não escolhida).
- Idiomas além de português e inglês.

## Riscos que continuam

- **Painel aberto no computador do agente.** Se o navegador ou o celular que o agente controla estiver logado no Control Center, a separação entre propor e aprovar deixa de valer, e o agente veria endereços. Regra de operação: nunca entrar no painel com o navegador do OpenBot. Reforço futuro: aval por passkey ou OD Key.
- **Filtro de dados pessoais não é perfeito.** Ele retira e-mails, telefones, links e números longos; um nome assinado no texto pode passar. Antes de ligar, medir o filtro com um conjunto de respostas de exemplo, sem dados reais.
- **Quem parou há muito tempo.** Sem prazo máximo, o grupo 3 pode escrever a quem sumiu há meses, que tem mais chance de ignorar ou marcar como spam (o que bloqueia o endereço).
- **Texto da pessoa pode tentar dar ordens ao agente.** O dano é limitado pelos escopos e pelo aval, mas quem aprova deve ler o texto inteiro.
- **Chave do Resend.** Para ler e-mails recebidos, a chave precisa de acesso total à conta do Resend. Ela fica só no servidor, nunca com o agente.
- **Cota do Resend.** No plano grátis são 100 e-mails por dia e 3.000 por mês somando enviados e recebidos, incluindo os lembretes do ReReminder. A reserva do R10 segura só o que o pacote envia.
- **Spam no subdomínio pode parar os lembretes (risco aceito para o piloto em 22/12/2026).** Qualquer pessoa pode escrever para qualquer endereço do subdomínio, e cada e-mail recebido gasta a cota. Na documentação consultada, o Resend não oferece restringir endereços nem bloquear remetentes no recebimento (a lista de bloqueio dele vale para envio). O filtro do pacote age depois da cota já gasta, e o endereço impossível de adivinhar (R14) não evita isso. Há o alerta do R36; se disparar, o passo combinado é passar ao plano Pro (a compra é de André, na hora). Desligar o recebimento é uma ação manual no Resend ou no DNS.
- **Token ROTINA roubado.** Quem o tiver consegue ver contagens e modelos e disparar o modelo já publicado a quem já se encaixa, até o teto do dia (5 no começo, 25 no máximo), uma vez por conta. Não escolhe destinatário nem texto.
- **Separação dos dois agentes.** É regra de operação: os dois rodam no mesmo computador, e o software do pacote não consegue provar que um não alcança o cofre do outro.

## Decisões de produto (André, 22/12/2026)

- **Contas já cadastradas:** recebem todas as que ainda se encaixam num grupo, sem limite de idade. Continuam de fora as que já ficam só no relatório (anteriores ao registro de atividade, empresa ou família, administração, apagadas) e quem se descadastrou.
- **Grupo 3 por e-mail:** "sim...vamos começar com email..." O push fica para a etapa posterior e a hora real da ação vai junto (orientação repassada por Teo).
- **Push, quando entrar:** iOS e Android.
- **Spam na cota do Resend:** plano grátis com alerta; o risco de spam parar os lembretes está aceito para o piloto. Se o alerta disparar, passar ao plano Pro.
- **Seguir para desenvolvimento** (relato de Teo).

Em aberto: aprovar o texto do e-mail do grupo 3.

## Padrões adotados (mude se quiser)

- Remetente: "André, do ReReminder", no subdomínio dedicado.
- Teto automático começando em 5 por dia, até 25; 40 envios no total; janela das 9h às 18h; aval de 10 minutos.
- Prazos do R28.
- Sem idioma registrado, o contato vai em português.
- Resposta liberada ao agente só com DMARC aprovado; o resto a administração libera no painel.
- Respostas aprovadas podem usar a reserva de cota (há alguém esperando); só os contatos automáticos param antes dela.
- Token vale 30 dias; o painel mostra quando vence.
- Fila própria chamada `feedback`.
- Limites do alerta de cota (R36).
- Envio às contas já cadastradas da mais nova para a mais antiga.
- Grupo 3 sem prazo máximo de inatividade.
- Quando o teto do dia não dá para todos, os grupos são atendidos na ordem 1, 2, 3.
