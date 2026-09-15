<?php
/*
 * ALEQUIZÃO Combustíveis · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
// Copie para config.php e preencha. O config.php NÃO vai para o git.
return [
    'db' => [
        'host'  => '127.0.0.1',
        'nome'  => 'gasolina-api',
        'usuario' => 'usuario_do_banco',
        'senha' => 'senha_do_banco',
    ],
    // Ponto central das coletas (Maceió) e raio máximo aceito pela SEFAZ.
    'coleta' => [
        'latitude'  => -9.6432331,
        'longitude' => -35.7190686,
        'raio'      => 15,
    ],
];
