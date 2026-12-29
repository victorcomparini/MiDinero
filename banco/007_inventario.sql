-- Inventário de móveis e eletrodomésticos: garantia, valor, manutenções e arquivos.

CREATE TABLE itens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    nome VARCHAR(80) NOT NULL,
    tipo ENUM('eletrodomestico','movel','eletronico','outro') NOT NULL,
    comodo VARCHAR(40) NOT NULL DEFAULT '',
    modelo VARCHAR(80) NOT NULL DEFAULT '' COMMENT 'Marca e modelo',
    numero_serie VARCHAR(60) NOT NULL DEFAULT '',
    comprado_em DATE NULL,
    loja VARCHAR(60) NOT NULL DEFAULT '',
    valor_pago DECIMAL(12,2) NULL,
    valor_atual DECIMAL(12,2) NULL COMMENT 'Informado à mão. Vazio: vale o valor pago',
    garantia_ate DATE NULL,
    garantia_aviso SMALLINT UNSIGNED NULL COMMENT 'Quantos dias antes avisar. Vazio: não avisa',
    manual_link VARCHAR(1000) NOT NULL DEFAULT '',
    observacao VARCHAR(500) NOT NULL DEFAULT '',
    projeto_id INT UNSIGNED NULL COMMENT 'Projeto de compra que deu origem ao item',
    UNIQUE KEY uk_itens_dono (id, usuario_id),
    UNIQUE KEY uk_itens_projeto (projeto_id),
    KEY ix_itens_garantia (usuario_id, garantia_ate),
    CONSTRAINT fk_itens_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id),
    CONSTRAINT fk_itens_projeto FOREIGN KEY (projeto_id, usuario_id) REFERENCES projetos (id, usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE item_manutencoes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    item_id INT UNSIGNED NOT NULL,
    data DATE NOT NULL,
    descricao VARCHAR(200) NOT NULL,
    custo DECIMAL(12,2) NULL,
    CONSTRAINT fk_manutencoes_item FOREIGN KEY (item_id, usuario_id) REFERENCES itens (id, usuario_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE item_arquivos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    item_id INT UNSIGNED NOT NULL,
    tipo ENUM('foto','nota','manual') NOT NULL,
    nome VARCHAR(150) NOT NULL COMMENT 'Nome original, só para mostrar',
    formato ENUM('jpg','png','webp','pdf') NOT NULL,
    guardado CHAR(32) NOT NULL COMMENT 'Nome do arquivo no disco',
    CONSTRAINT fk_arquivos_item FOREIGN KEY (item_id, usuario_id) REFERENCES itens (id, usuario_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
