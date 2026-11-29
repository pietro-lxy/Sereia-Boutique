-- ============================================================
--  Sereia Boutique - Script de instalacao do banco de dados
--  Executar uma vez para criar o banco do zero.
--
--  Apos rodar este script, acesse:
--    http://localhost/PHP/gerar_admin.php
--  para criar o usuario administrador.
-- ============================================================

DROP DATABASE IF EXISTS controle_acesso;
CREATE DATABASE controle_acesso
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE controle_acesso;

-- ------------------------------------------------------------
--  Tabela de usuarios
-- ------------------------------------------------------------
CREATE TABLE usuarios (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome       VARCHAR(100)  NOT NULL,
    email      VARCHAR(100)  NOT NULL UNIQUE,
    senha      VARCHAR(255)  NOT NULL,
    is_admin   TINYINT(1)    NOT NULL DEFAULT 0,
    created_at TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------------------------
--  Tabela de produtos
-- ------------------------------------------------------------
CREATE TABLE produtos (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    titulo       VARCHAR(150)   NOT NULL,
    descricao    TEXT           NOT NULL,
    preco        DECIMAL(10, 2) NOT NULL,
    tamanho      VARCHAR(10)    NOT NULL DEFAULT 'M',
    tipo_tamanho ENUM('letras','numerico') NOT NULL DEFAULT 'letras',
    imagem       VARCHAR(255)   NOT NULL,
    imagem2      VARCHAR(255)   DEFAULT NULL,
    imagem3      VARCHAR(255)   DEFAULT NULL,
    imagem4      VARCHAR(255)   DEFAULT NULL,
    data_criacao TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------------------------
--  Tabela de estoque por tamanho
--
--  Cada linha registra quantas unidades de um tamanho existem
--  em estoque para um produto. Tamanhos: PP, P, M, G, GG
--
--  quantidade          = estoque fisico (so baixa quando o pagamento
--                        e confirmado)
--  quantidade_reservada = unidades retidas por pedidos 'pendente'
--                        (checkout iniciado, ainda nao pago)
--
--  Estoque disponivel para venda = quantidade - quantidade_reservada
-- ------------------------------------------------------------
CREATE TABLE estoque_tamanhos (
    id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    produto_id           INT UNSIGNED NOT NULL,
    tamanho              VARCHAR(10) NOT NULL,
    quantidade           INT UNSIGNED NOT NULL DEFAULT 0,
    quantidade_reservada INT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uk_produto_tamanho (produto_id, tamanho),
    CONSTRAINT fk_estoque_produto
        FOREIGN KEY (produto_id) REFERENCES produtos(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
--  Reservas de carrinho (temporarias)
--
--  Ao adicionar um item ao carrinho, as unidades ficam retidas
--  para aquele usuario por 10 minutos. Enquanto expira_em > NOW(),
--  elas NAO estao disponiveis para os demais usuarios.
--  Depois de expirar, voltam a ficar disponiveis automaticamente
--  (a disponibilidade e calculada por timestamp; as linhas
--  vencidas sao apenas limpeza).
--
--  O timer e unico por carrinho: todas as linhas do usuario
--  compartilham o mesmo expira_em (definido ao adicionar o 1o item).
--
--  Disponivel p/ um usuario = quantidade - quantidade_reservada
--      - SUM(reservas ativas de OUTROS usuarios)
-- ------------------------------------------------------------
CREATE TABLE carrinho_reservas (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    produto_id INT UNSIGNED NOT NULL,
    tamanho    VARCHAR(10) NOT NULL,
    quantidade INT UNSIGNED NOT NULL,
    expira_em  DATETIME NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_reserva_usuario_item (usuario_id, produto_id, tamanho),
    KEY idx_reserva_item_expira (produto_id, tamanho, expira_em),
    KEY idx_reserva_expira (expira_em),
    CONSTRAINT fk_reserva_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_reserva_produto
        FOREIGN KEY (produto_id) REFERENCES produtos(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
--  Tabela de pedidos
--
--  Um pedido nasce 'pendente' ao iniciar o checkout, com
--  expira_em definido (reserva temporaria de estoque).
--  Transicoes: pendente -> pago | cancelado | expirado
-- ------------------------------------------------------------
CREATE TABLE pedidos (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    total      DECIMAL(10, 2) NOT NULL,
    status     ENUM('pendente','pago','cancelado','expirado') NOT NULL DEFAULT 'pendente',
    expira_em  DATETIME NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pedidos_usuario (usuario_id),
    KEY idx_pedidos_status_expira (status, expira_em),
    CONSTRAINT fk_pedidos_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
--  Itens do pedido (preco_unitario e um snapshot do momento
--  da reserva)
-- ------------------------------------------------------------
CREATE TABLE pedido_itens (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pedido_id      INT UNSIGNED NOT NULL,
    produto_id     INT UNSIGNED NOT NULL,
    tamanho        VARCHAR(10) NOT NULL,
    quantidade     INT UNSIGNED NOT NULL,
    preco_unitario DECIMAL(10, 2) NOT NULL,
    KEY idx_itens_pedido (pedido_id),
    KEY idx_itens_produto (produto_id),
    CONSTRAINT fk_itens_pedido
        FOREIGN KEY (pedido_id) REFERENCES pedidos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_itens_produto
        FOREIGN KEY (produto_id) REFERENCES produtos(id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
--  Auditoria de movimentacoes de estoque
--
--  'quantidade' guarda o valor absoluto movimentado nos tipos
--  automaticos (reserva, baixa_venda, estorno_cancelamento).
--  Em 'ajuste_manual' pode ser negativa (correcao de estoque).
-- ------------------------------------------------------------
CREATE TABLE movimentacoes_estoque (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    produto_id    INT UNSIGNED NOT NULL,
    tamanho       VARCHAR(10) NOT NULL,
    tipo          ENUM('reserva','baixa_venda','estorno_cancelamento','ajuste_manual') NOT NULL,
    quantidade    INT NOT NULL,
    pedido_id     INT UNSIGNED NULL,
    data_registro TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mov_produto_tamanho (produto_id, tamanho),
    KEY idx_mov_pedido (pedido_id),
    CONSTRAINT fk_mov_produto
        FOREIGN KEY (produto_id) REFERENCES produtos(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_mov_pedido
        FOREIGN KEY (pedido_id) REFERENCES pedidos(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;
