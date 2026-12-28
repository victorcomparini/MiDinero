-- Fase 4: poupanças e seus movimentos.

CREATE TABLE poupancas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    nome VARCHAR(60) NOT NULL,
    banco VARCHAR(60) NOT NULL DEFAULT '',
    excluida_em DATETIME NULL COMMENT 'Excluída, mas mantida pelo histórico dos bancos',
    UNIQUE KEY uk_poupancas_dono (id, usuario_id),
    CONSTRAINT fk_poupancas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE poupanca_taxas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    poupanca_id INT UNSIGNED NOT NULL,
    desde DATE NOT NULL COMMENT 'Mudar a taxa não altera o que já rendeu antes desta data',
    taxa DECIMAL(12,8) NOT NULL COMMENT 'Rendimento por dia corrido, em %',
    UNIQUE KEY uk_taxas_data (poupanca_id, desde),
    CONSTRAINT fk_taxas_poupanca FOREIGN KEY (poupanca_id, usuario_id) REFERENCES poupancas (id, usuario_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE poupanca_movimentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    poupanca_id INT UNSIGNED NOT NULL,
    tipo ENUM('inicial','deposito','resgate','acerto') NOT NULL COMMENT 'No acerto, o valor é o saldo real naquele dia',
    valor DECIMAL(12,2) NOT NULL,
    data DATE NOT NULL,
    conta_bancaria_id INT UNSIGNED NULL COMMENT 'De onde sai o depósito ou onde entra o resgate',
    KEY ix_movimentos_data (usuario_id, data),
    CONSTRAINT fk_movimentos_poupanca FOREIGN KEY (poupanca_id, usuario_id) REFERENCES poupancas (id, usuario_id) ON DELETE CASCADE,
    CONSTRAINT fk_movimentos_bancaria FOREIGN KEY (conta_bancaria_id, usuario_id) REFERENCES contas_bancarias (id, usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
