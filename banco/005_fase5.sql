-- Fase 5: dashboards montados pelo usuário.

CREATE TABLE dashboards (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    nome VARCHAR(40) NOT NULL,
    UNIQUE KEY uk_dashboards_dono (id, usuario_id),
    CONSTRAINT fk_dashboards_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE dashboard_blocos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    dashboard_id INT UNSIGNED NOT NULL,
    titulo VARCHAR(80) NOT NULL DEFAULT '' COMMENT 'Vazio: o sistema escreve um título',
    dado VARCHAR(20) NOT NULL,
    periodo VARCHAR(20) NOT NULL,
    grafico VARCHAR(20) NOT NULL,
    posicao INT UNSIGNED NOT NULL,
    UNIQUE KEY uk_blocos_dono (id, usuario_id),
    CONSTRAINT fk_blocos_dashboard FOREIGN KEY (dashboard_id, usuario_id) REFERENCES dashboards (id, usuario_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE dashboard_bloco_categorias (
    bloco_id INT UNSIGNED NOT NULL,
    categoria_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (bloco_id, categoria_id),
    CONSTRAINT fk_bloco_categorias_bloco FOREIGN KEY (bloco_id, usuario_id) REFERENCES dashboard_blocos (id, usuario_id) ON DELETE CASCADE,
    CONSTRAINT fk_bloco_categorias_categoria FOREIGN KEY (categoria_id, usuario_id) REFERENCES categorias (id, usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
