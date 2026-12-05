-- Atualização v8: biblioteca de mídia.
-- Índice em media_library.caminho (usado pelo mapa de uso, pela tela de detalhes e pela conversão para WebP).
-- Seguro para rodar mais de uma vez: só cria o índice se ele ainda não existir.
SET @existe := (SELECT COUNT(*) FROM information_schema.statistics
                WHERE table_schema = DATABASE() AND table_name = 'media_library' AND index_name = 'idx_media_caminho');
SET @sql := IF(@existe = 0, 'ALTER TABLE `media_library` ADD INDEX `idx_media_caminho` (`caminho`(191))', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

INSERT INTO `configuracoes` (`chave`, `valor`, `grupo`) VALUES ('schema_versao', '8', 'sistema')
ON DUPLICATE KEY UPDATE `valor` = VALUES(`valor`);
