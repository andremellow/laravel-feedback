# laravel-feedback — regras para agentes

Pacote Laravel (nome provisório) para colher retorno e conversar com pessoas usuárias. Primeiro app: ReReminder.

## Estado

- Em desenvolvimento: já há código em `src/`, `tests/` e `resources/`, com `README.md`. Regras em `.specify/memory/constitution.md`; spec e andamento em `specs/001-feedback-pilot/` (ver `tasks.md`).
- Spec 001 liberada para desenvolvimento em 22/12/2026 (relato de Teo); quem programa é o agente Desenvolvedor Laravel. Primeira versão só com e-mail.

## Regras

- Os arquivos deste projeto ficam só neste repositório.
- Commit, push e repositório no GitHub só com pedido.
- Não enviar e-mail ou push, não criar token ou chave, não mudar DNS ou Resend sem aprovação.
- Specs em português; código e textos de interface em inglês, com `pt_BR`.
- Código segue `andremellow/laravel-standard`.
- O agente que lê respostas nunca tem o token ROTINA; a rotina ROTINA nunca lê conversas. Agentes, rotinas e cofres separados.
- O agente nunca entra no painel de administração.
