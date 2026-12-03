SET NAMES utf8mb4;
CREATE DATABASE IF NOT EXISTS senai_erp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE senai_erp;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS eventos_integracao, pedidos_pdv, mensagens_ticket, tickets, vendas_crm, vendas, clientes, funcionarios;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE funcionarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    senha VARCHAR(255) NOT NULL,
    perfil VARCHAR(30) NOT NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE clientes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    telefone VARCHAR(20) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    cpf VARCHAR(14) NOT NULL UNIQUE,
    senha VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE vendas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cliente_id INT NOT NULL,
    codigo_fiscal VARCHAR(50) NOT NULL UNIQUE,
    valor_total DECIMAL(10,2) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (cliente_id) REFERENCES clientes(id)
) ENGINE=InnoDB;

CREATE TABLE vendas_crm (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cliente_id INT NOT NULL,
    atendente_id INT NOT NULL,
    status_prospeccao ENUM('contatado','negociacao','venda_realizada','recusado') NOT NULL DEFAULT 'contatado',
    valor_estimado DECIMAL(10,2) NOT NULL DEFAULT 0,
    observacoes TEXT,
    pedido_id INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (cliente_id) REFERENCES clientes(id),
    FOREIGN KEY (atendente_id) REFERENCES funcionarios(id)
) ENGINE=InnoDB;

CREATE TABLE tickets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cliente_id INT NOT NULL,
    venda_id INT NOT NULL UNIQUE,
    atendente_id INT NULL,
    codigo_fiscal VARCHAR(50) NOT NULL,
    tipo_suporte ENUM('duvida','reembolso','troca','atraso_entrega','pagamento','outro') NOT NULL,
    status_suporte ENUM('aberto','em_andamento','resolvido') NOT NULL DEFAULT 'aberto',
    descricao TEXT NOT NULL,
    aprovado TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (cliente_id) REFERENCES clientes(id),
    FOREIGN KEY (venda_id) REFERENCES vendas(id),
    FOREIGN KEY (atendente_id) REFERENCES funcionarios(id)
) ENGINE=InnoDB;

CREATE TABLE mensagens_ticket (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT NOT NULL,
    remetente_tipo ENUM('cliente','atendente') NOT NULL,
    remetente_id INT NOT NULL,
    mensagem TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
    INDEX (ticket_id, id)
) ENGINE=InnoDB;

CREATE TABLE pedidos_pdv (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cliente_id INT NOT NULL,
    venda_crm_id INT NOT NULL UNIQUE,
    valor DECIMAL(10,2) NOT NULL,
    status ENUM('aguardando_pagamento','pago','cancelado') NOT NULL DEFAULT 'aguardando_pagamento',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (cliente_id) REFERENCES clientes(id),
    FOREIGN KEY (venda_crm_id) REFERENCES vendas_crm(id)
) ENGINE=InnoDB;

CREATE TABLE eventos_integracao (
    id INT AUTO_INCREMENT PRIMARY KEY,
    squad_destino ENUM('estoque','financeiro','pdv','logistica') NOT NULL,
    tipo VARCHAR(60) NOT NULL,
    referencia_id INT NOT NULL,
    payload TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (squad_destino, id)
) ENGINE=InnoDB;

INSERT INTO funcionarios (nome, email, senha, perfil) VALUES
('Ana Atendente', 'atendente@senai.local', '$2y$10$oZin1PXunnPLYGPVhLv9WuqgKxP2pjoaKXNh9/6NL7SE7ICaSABsS', 'atendente_crm'),
('Carlos Caixa',  'caixa@senai.local',     '$2y$10$oZin1PXunnPLYGPVhLv9WuqgKxP2pjoaKXNh9/6NL7SE7ICaSABsS', 'caixa_pdv');

INSERT INTO clientes (nome, telefone, email, cpf, senha) VALUES
('Maria Sousa', '(12) 99111-2233', 'maria@email.com', '52998224725', '$2y$10$oZin1PXunnPLYGPVhLv9WuqgKxP2pjoaKXNh9/6NL7SE7ICaSABsS'),
('João Lima',   '(12) 99222-3344', 'joao@email.com',  '11144477735', '$2y$10$oZin1PXunnPLYGPVhLv9WuqgKxP2pjoaKXNh9/6NL7SE7ICaSABsS'),
('Paula Reis',  '(12) 99333-4455', 'paula@email.com', '39053344705', '$2y$10$oZin1PXunnPLYGPVhLv9WuqgKxP2pjoaKXNh9/6NL7SE7ICaSABsS');

INSERT INTO vendas (cliente_id, codigo_fiscal, valor_total, created_at) VALUES
(1, 'NF-8701', 249.90, NOW() - INTERVAL 40 DAY),
(1, 'NF-8790', 89.90,  NOW() - INTERVAL 60 DAY),
(1, 'NF-8812', 520.00, NOW() - INTERVAL 75 DAY),
(1, 'NF-8820', 135.50, NOW() - INTERVAL 90 DAY),
(2, 'NF-8655', 310.00, NOW() - INTERVAL 120 DAY),
(2, 'NF-8601', 75.00,  NOW() - INTERVAL 150 DAY),
(2, 'NF-8590', 199.00, NOW() - INTERVAL 180 DAY);

INSERT INTO tickets (cliente_id, venda_id, codigo_fiscal, tipo_suporte, status_suporte, descricao, atendente_id) VALUES
(1, 3, 'NF-8812', 'reembolso',      'aberto',       'Produto chegou com defeito, quero o reembolso.', NULL),
(1, 4, 'NF-8820', 'atraso_entrega', 'aberto',       'Meu pedido está atrasado há 5 dias.', NULL),
(1, 2, 'NF-8790', 'troca',          'em_andamento', 'A minha encomenda chegou danificada.', 1),
(1, 1, 'NF-8701', 'duvida',         'resolvido',    'Como funciona a garantia?', 1);

INSERT INTO mensagens_ticket (ticket_id, remetente_tipo, remetente_id, mensagem) VALUES
(1, 'cliente',   1, 'Produto chegou com defeito, quero o reembolso.'),
(2, 'cliente',   1, 'Meu pedido está atrasado há 5 dias.'),
(3, 'cliente',   1, 'A minha encomenda chegou danificada.'),
(3, 'atendente', 1, 'Lamentamos! Vamos abrir a troca.'),
(4, 'cliente',   1, 'Como funciona a garantia?'),
(4, 'atendente', 1, 'A garantia é de 90 dias a partir da entrega. Ticket encerrado!');

INSERT INTO vendas_crm (cliente_id, atendente_id, status_prospeccao, valor_estimado, observacoes) VALUES
(2, 1, 'negociacao', 450.00, 'Cliente interessado em renovar o kit. Retornar sexta.'),
(3, 1, 'contatado',  0.00,   'Primeiro contato, ainda sem compras.');
