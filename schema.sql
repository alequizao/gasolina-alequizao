-- ALEQUIZÃO Combustíveis · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
-- https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.

CREATE TABLE IF NOT EXISTS postos (
  cnpj           CHAR(14)      NOT NULL,
  razao_social   VARCHAR(190)  NOT NULL DEFAULT '',
  nome_fantasia  VARCHAR(190)  NOT NULL DEFAULT '',
  logradouro     VARCHAR(190)  NOT NULL DEFAULT '',
  numero         VARCHAR(30)   NOT NULL DEFAULT '',
  bairro         VARCHAR(120)  NOT NULL DEFAULT '',
  cep            VARCHAR(12)   NOT NULL DEFAULT '',
  municipio      VARCHAR(120)  NOT NULL DEFAULT '',
  codigo_ibge    INT UNSIGNED  NULL,
  uf             CHAR(2)       NOT NULL DEFAULT 'AL',
  latitude       DECIMAL(10,7) NULL,
  longitude      DECIMAL(10,7) NULL,
  criado_em      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (cnpj),
  KEY idx_municipio (municipio),
  KEY idx_bairro (bairro),
  KEY idx_geo (latitude, longitude)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Histórico de preços: uma linha por (posto, combustível, momento da venda).
-- A chave única evita gravar o mesmo registro duas vezes a cada sincronização.
CREATE TABLE IF NOT EXISTS precos (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  cnpj             CHAR(14)      NOT NULL,
  combustivel      TINYINT UNSIGNED NOT NULL,   -- 1..6, mesmos códigos da SEFAZ
  produto          VARCHAR(190)  NOT NULL DEFAULT '',
  valor_declarado  DECIMAL(8,4)  NULL,
  valor_venda      DECIMAL(10,6) NULL,
  data_venda       DATETIME      NOT NULL,
  coletado_em      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_registro (cnpj, combustivel, data_venda),
  KEY idx_busca (combustivel, data_venda),
  KEY idx_posto (cnpj, combustivel, data_venda),
  CONSTRAINT fk_precos_posto FOREIGN KEY (cnpj) REFERENCES postos (cnpj) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Preço atual de cada posto por combustível: o que a API responde na maioria das chamadas.
CREATE TABLE IF NOT EXISTS precos_atuais (
  cnpj             CHAR(14)      NOT NULL,
  combustivel      TINYINT UNSIGNED NOT NULL,
  produto          VARCHAR(190)  NOT NULL DEFAULT '',
  valor_declarado  DECIMAL(8,4)  NULL,
  valor_venda      DECIMAL(10,6) NULL,
  data_venda       DATETIME      NOT NULL,
  atualizado_em    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (cnpj, combustivel),
  KEY idx_ranking (combustivel, valor_declarado),
  CONSTRAINT fk_atuais_posto FOREIGN KEY (cnpj) REFERENCES postos (cnpj) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Registro de cada sincronização, para saber se o cron está rodando.
CREATE TABLE IF NOT EXISTS sincronizacoes (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  iniciado_em   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  terminado_em  DATETIME      NULL,
  postos_vistos INT UNSIGNED  NOT NULL DEFAULT 0,
  precos_novos  INT UNSIGNED  NOT NULL DEFAULT 0,
  erro          VARCHAR(255)  NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
