<?php

return [
    'enabled' => (bool) env('OLLAMA_ENABLED', true),

    'url' => rtrim((string) env('OLLAMA_URL', 'http://localhost:11434'), '/'),

    'model' => (string) env('OLLAMA_MODEL', 'llama3.1'),

    'timeout' => (int) env('OLLAMA_TIMEOUT', 300),

    // Stilte zonder tokens: de verbinding sluiten maakt de runner vrij voor de volgende taal.
    'read_timeout' => (int) env('OLLAMA_READ_TIMEOUT', 120),

    // Volledige modelcontext (16k) maakt een alinea minutenlang rekenen. 4096 volstaat voor een vertaling.
    'num_ctx' => (int) env('OLLAMA_NUM_CTX', 4096),

    'batch_limit' => (int) env('OLLAMA_TRANSLATION_BATCH_LIMIT', 25),
];
