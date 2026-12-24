-- Fase 2: forma de pagamento, entradas e transferências entre bancos.

ALTER TABLE despesas
    ADD COLUMN forma ENUM('pix','debito','boleto','dinheiro','transferencia') NULL COMMENT 'Vazia nas despesas anteriores à fase 2' AFTER valor;

CREATE TABLE entradas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    categoria_id INT UNSIGNED NOT NULL,
    conta_bancaria_id INT UNSIGNED NOT NULL,
    origem VARCHAR(80) NOT NULL COMMENT 'De quem veio o dinheiro',
    motivo VARCHAR(120) NOT NULL DEFAULT '',
    valor DECIMAL(12,2) NOT NULL,
    data DATE NOT NULL,
    KEY ix_entradas_data (usuario_id, data),
    CONSTRAINT fk_entradas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id),
    CONSTRAINT fk_entradas_categoria FOREIGN KEY (categoria_id, usuario_id) REFERENCES categorias (id, usuario_id),
    CONSTRAINT fk_entradas_bancaria FOREIGN KEY (conta_bancaria_id, usuario_id) REFERENCES contas_bancarias (id, usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE transferencias (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    origem_id INT UNSIGNED NOT NULL,
    destino_id INT UNSIGNED NOT NULL,
    descricao VARCHAR(120) NOT NULL DEFAULT '',
    valor DECIMAL(12,2) NOT NULL,
    data DATE NOT NULL,
    KEY ix_transferencias_data (usuario_id, data),
    CONSTRAINT fk_transferencias_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id),
    CONSTRAINT fk_transferencias_origem FOREIGN KEY (origem_id, usuario_id) REFERENCES contas_bancarias (id, usuario_id),
    CONSTRAINT fk_transferencias_destino FOREIGN KEY (destino_id, usuario_id) REFERENCES contas_bancarias (id, usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
