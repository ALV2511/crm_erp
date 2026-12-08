# CRM Vértice

Aplicação PHP para atendimento ao cliente, com uma interface renderizada no servidor, sem JavaScript, além de uma API JSON para integrações.

## Requisitos e configuração

- PHP com as extensões PDO MySQL e mbstring
- MySQL

1. Copie `.env.example` para `.env` e configure o banco de dados e `API_KEY_INTEGRACAO`.
2. Importe `database/schema.sql` no MySQL. O script recria as tabelas e inclui dados de demonstração.
3. Configure o servidor web para apontar à pasta do projeto.
4. Acesse `/index.php` para entrar na central. Clientes podem criar a própria conta; funcionários usam o botão **Acesso de funcionário** na mesma tela.

## Interface web

- **Clientes:** cadastro e login, consulta das próprias compras, abertura de um ticket por compra, acompanhamento do status e conversa com a equipe.
- **Equipe:** login de funcionário ativo, consultando a tabela mantida pelo RH, painel de métricas, lista e filtros de tickets, conversa, transições de status, aprovação de trocas e reembolsos, consulta de clientes por CPF/ID e visualização de eventos de integração.
- Formulários usam requisições HTTP tradicionais e proteção CSRF; a interface não carrega nem executa JavaScript.
- O navegador não recebe a chave de integração. As rotas JSON permanecem destinadas aos sistemas integrados e continuam protegidas por `X-API-Key`.

As rotas da API exigem a chave configurada em `API_KEY_INTEGRACAO`, enviada no cabeçalho `X-API-Key`.

## API

| Método | Rota | Descrição |
|---|---|---|
| `GET` | `/api/clientes.php?cpf=...` ou `?id=...` | Consulta cliente |
| `POST` | `/api/clientes.php` | Cadastra cliente a partir de JSON |
| `GET` | `/api/eventos.php?squad=...&apos=ID` | Lista eventos novos para `estoque`, `financeiro`, `pdv` ou `logistica` |
| `GET` | `/api/metricas.php` | Retorna indicadores de tickets e vendas |

As respostas são JSON. A conta de demonstração de cliente está no `database/schema.sql`; a senha é `senai123`. O acesso de funcionário verifica o hash de senha com `password_verify`; a tabela deve conter `id`, `nome`, `email`, `senha`, `perfil` e `ativo`, com `ativo = 1` para contas habilitadas. Configure `RH_DB_HOST`, `RH_DB_PORT`, `RH_DB_NAME`, `RH_DB_USER` e `RH_DB_PASS` para apontar a uma base separada; por padrão, a conexão principal é reutilizada. `RH_FUNCIONARIOS_TABLE` escolhe a tabela (somente nome simples, sem schema). Recomenda-se credencial do banco com permissão apenas de leitura para essa tabela. Nenhuma senha ou cadastro de funcionário é criado ou alterado pelo CRM.

## Serviços e processamento agendado

`includes/TicketService.php` contém as regras de tickets, mensagens, transições de status e notificações de integração.

`index.php` fornece a interface web e `assets/app.css` define seu layout responsivo. O fluxo agendado para encerrar tickets inativos continua sendo executado pelo comando de cron abaixo.

Para encerrar tickets em andamento sem atividade há 24 horas:

```sh
php cron/finalizar_inativos.php 24
```

Esse comando deve ser executado pelo Agendador de Tarefas do Windows ou pelo cron.

As tabelas `funcionarios`, `vendas` e `pedidos_pdv` permitem executar o backend isoladamente. Na autenticação, o CRM apenas consulta a tabela do RH; as operações de tickets usam o identificador do funcionário como referência na base do CRM, então mantenha os IDs compatíveis. O arquivo `database/schema.sql` é para instalação/demonstração, pois recria tabelas e inclui dados de exemplo; não o execute sobre uma base de produção do RH.
