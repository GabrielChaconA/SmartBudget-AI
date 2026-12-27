<?php

return [
    // Peticiones de chat por usuario (cada una ocupa la GPU/CPU del servidor de IA).
    'rate_per_minute' => (int) env('AI_CHAT_RATE_PER_MINUTE', 6),
    'rate_per_day' => (int) env('AI_CHAT_RATE_PER_DAY', 150),

    'history_messages' => 12,
    'max_message_length' => 1000,

    // Límites del contexto financiero que se envía al modelo (FinancialContextBuilder).
    'context' => [
        'max_items' => 15,
        'max_transactions' => 8,
        'max_fund_movements' => 5,
        'transactions_days' => 180,
        'history_months' => 6,
        'average_months' => 3,
        'max_priced_investments' => 10,
    ],
];
