# Backend do CRM

Serviços PHP e API JSON para clientes, eventos de integração e indicadores do CRM. Não inclui interface web.

## Requisitos e configuração

- PHP com as extensões PDO MySQL e mbstring
- MySQL

1. Copie `.env.example` para `.env` e configure o banco de dados e `API_KEY_INTEGRACAO`.
2. Importe `database/schema.sql` no MySQL. O script recria as tabelas e inclui dados de demonstração.
3. Configure o servidor web para apontar à pasta do projeto.

As rotas da API exigem a chave configurada em `API_KEY_INTEGRACAO`, enviada no cabeçalho `X-API-Key`.

## API

| Método | Rota | Descrição |
|---|---|---|
| `GET` | `/api/clientes.php?cpf=...` ou `?id=...` | Consulta cliente |
| `POST` | `/api/clientes.php` | Cadastra cliente a partir de JSON |
| `GET` | `/api/eventos.php?squad=...&apos=ID` | Lista eventos novos para `estoque`, `financeiro`, `pdv` ou `logistica` |
| `GET` | `/api/metricas.php` | Retorna indicadores de tickets e vendas |

As respostas são JSON. As credenciais das contas de demonstração estão no `database/schema.sql`; a senha é `senai123`.

## Serviços e processamento agendado

`includes/TicketService.php` contém as regras de tickets, mensagens, transições de status e notificações de integração.

Para encerrar tickets em andamento sem atividade há 24 horas:

```sh
php cron/finalizar_inativos.php 24
```

Esse comando deve ser executado pelo Agendador de Tarefas do Windows ou pelo cron.

As tabelas `funcionarios`, `vendas` e `pedidos_pdv` permitem executar o backend isoladamente. Na integração, conecte-as às tabelas correspondentes dos outros sistemas.
