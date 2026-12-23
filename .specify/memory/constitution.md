# Constituição do laravel-feedback

Pacote Laravel reutilizável para colher retorno de pessoas usuárias e conversar com elas por e-mail (push curto fica para uma etapa posterior, opcional e só com aceite). Nome provisório. Primeiro app: ReReminder.

## Princípios

### I. O agente nunca vê quem é a pessoa

Nenhuma ferramenta MCP, resposta, erro ou log acessível por token pode conter endereço de e-mail, nome, telefone, lista de pessoas ou id interno de usuário. Só saem contagens, códigos opacos (sem significado fora do pacote), modelos publicados e texto de resposta já filtrado.

Exceção única: o texto que a própria pessoa escreveu numa resposta pode citar um nome ou algo sobre ela que o filtro não reconhece. E-mails, telefones, links e números longos são retirados.

### II. Chave vazada não vira phishing nem extração

Nenhum token escolhe destinatário, assunto, links ou anexos. Nenhum token cria, edita ou publica modelo, aprova mensagem ou liga o envio. Cada ferramenta nova precisa responder por escrito: "o que alguém faz com este token roubado?". Quem lê texto de pessoa usuária não guarda token que dispara envio.

### III. Gente aprova texto livre

Texto que não é um modelo publicado só sai depois de um aval no painel, com login de quem administra. O aval vale uma vez, para aquele texto, naquela conversa, por poucos minutos.

### IV. Nunca enviar duas vezes por engano

A trava é uma chave única no banco, criada antes do envio. Nada de chamada HTTP dentro de transação. Resultado duvidoso vai para revisão humana, sem reenvio automático.

### V. Na dúvida, não contatar

Sinal incompleto, regra que mudou, descadastro, teto atingido ou envio desligado: só relatório.

### VI. O app é dono das pessoas e das regras de grupo

O pacote não lê tabelas do app. Cada app implementa um adaptador com os seus grupos. O pacote cuida de modelos, envio, recebimento, conversas, aprovação e auditoria.

### VII. Padrão da casa

Segue `andremellow/laravel-standard`: Actions, Services, Gateways, Policies, enums e Pest. Código e textos de interface em inglês na origem, com tradução `pt_BR`. Sem dependência paga (Flux Pro fica de fora).

### VIII. Dados pessoais com prazo

Todo dado pessoal guardado tem finalidade, prazo de apagamento e caminho de exclusão a pedido (LGPD).

## Fluxo

specify → clarify → plan → tasks → aprovação de André → implement. Sem implementação antes da aprovação. Commit e push só com pedido.

**Versão**: 1.0.3 | **Criada**: 2026-12-22
