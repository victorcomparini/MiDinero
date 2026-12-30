-- Entradas que se repetem todo mês com o mesmo valor. Cada mês vira uma linha em entradas,
-- que só conta no saldo a partir da sua data.

CREATE TABLE entradas_recorrentes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    categoria_id INT UNSIGNED NOT NULL,
    conta_bancaria_id INT UNSIGNED NOT NULL,
    origem VARCHAR(80) NOT NULL,
    motivo VARCHAR(120) NOT NULL DEFAULT '',
    valor DECIMAL(12,2) NOT NULL,
    dia TINYINT UNSIGNED NOT NULL,
    gerada_ate DATE NOT NULL COMMENT 'Dia 1 do último mês já lançado',
    ultimo_mes DATE NULL COMMENT 'Dia 1 do mês da última entrada. Vazio: sem data para acabar',
    UNIQUE KEY uk_recorrentes_dono (id, usuario_id),
    CONSTRAINT fk_recorrentes_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id),
    CONSTRAINT fk_recorrentes_categoria FOREIGN KEY (categoria_id, usuario_id) REFERENCES categorias (id, usuario_id),
    CONSTRAINT fk_recorrentes_bancaria FOREIGN KEY (conta_bancaria_id, usuario_id) REFERENCES contas_bancarias (id, usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE entradas
    ADD COLUMN recorrente_id INT UNSIGNED NULL COMMENT 'Preenchido quando se repete todo mês',
    ADD CONSTRAINT fk_entradas_recorrente FOREIGN KEY (recorrente_id, usuario_id) REFERENCES entradas_recorrentes (id, usuario_id);
