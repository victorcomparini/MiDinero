-- Fase 6: projetos de compra, com lojas e histórico de preços.

CREATE TABLE projetos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    nome VARCHAR(80) NOT NULL,
    preco_alvo DECIMAL(12,2) NULL,
    despesa_id INT UNSIGNED NULL COMMENT 'Preenchida quando o projeto foi comprado',
    UNIQUE KEY uk_projetos_dono (id, usuario_id),
    UNIQUE KEY uk_projetos_despesa (despesa_id),
    CONSTRAINT fk_projetos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id),
    CONSTRAINT fk_projetos_despesa FOREIGN KEY (despesa_id, usuario_id) REFERENCES despesas (id, usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE projeto_links (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    projeto_id INT UNSIGNED NOT NULL,
    loja VARCHAR(60) NOT NULL,
    link VARCHAR(1000) NOT NULL DEFAULT '' COMMENT 'Vazio para loja física',
    UNIQUE KEY uk_projeto_links_dono (id, usuario_id),
    CONSTRAINT fk_projeto_links_projeto FOREIGN KEY (projeto_id, usuario_id) REFERENCES projetos (id, usuario_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE projeto_precos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    link_id INT UNSIGNED NOT NULL,
    preco DECIMAL(12,2) NOT NULL,
    data DATE NOT NULL,
    UNIQUE KEY uk_projeto_precos_dia (link_id, data),
    CONSTRAINT fk_projeto_precos_link FOREIGN KEY (link_id, usuario_id) REFERENCES projeto_links (id, usuario_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
