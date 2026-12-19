<?php
declare(strict_types=1);

/**
 * Modelo de configuração de produção (SEM segredos reais).
 *
 * Copie este arquivo para config/config.php DENTRO da pasta privada (bingo-app/config/config.php),
 * FORA de qualquer raiz pública (public_html/), e preencha os dados do banco exclusivo da beta.
 */
return [
    'db' => [
        // Na Hostinger, geralmente 'localhost' ou '127.0.0.1' (confirme no hPanel > Bancos de Dados)
        'host' => 'localhost',
        'port' => 3306,
        'database' => 'NOME_DO_BANCO_BETA',
        'username' => 'USUARIO_EXCLUSIVO_BETA',
        'password' => 'SENHA_FORTE_EXCLUSIVA',
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'timezone' => 'America/Sao_Paulo',
        // URL base oficial de produção (sem barra final) — usada nos links de recuperação e acompanhamento
        'base_url' => 'https://bingo.webexpresso.com.br',
        // Mantenha SEMPRE false em produção para não expor detalhes internos de erro
        'debug' => false,
        'max_cards_per_room' => 200,
        'session_name' => 'BINGORECSESSID',
    ],
    // Integração opcional somente leitura via API oficial da Meta com Instagram Login.
    // O app e o card fixo da Gambare funcionam normalmente com 'enabled' => false.
    'instagram' => [
        'enabled' => false,
        'profile_handle' => '',
        'access_token' => '',
        'max_posts' => 3,
        'cache_ttl_seconds' => 7200,
        'request_timeout_seconds' => 8,
    ],
];
