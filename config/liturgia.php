<?php

return [
    // PIN sederhana untuk aksi kontrol (kosongkan untuk menonaktifkan)
    'pin' => env('LITURGIA_PIN'),

    // Token untuk endpoint MCP HTTP /mcp/liturgia (kosongkan = endpoint mati).
    // Buat acak, mis.: php -r "echo bin2hex(random_bytes(24)), PHP_EOL;"
    'mcp_token' => env('LITURGIA_MCP_TOKEN'),
];
