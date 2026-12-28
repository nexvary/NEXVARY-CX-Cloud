<?php

return [
    'invalid_csv' => 'Check currency, prefix and fields on line :line.',
    'csv_draft' => 'Select a disabled empty table in the same currency.',
    'scheduled_tariff' => 'A table with scheduled rates must retain its currency and history.',
    'tenant_required' => 'Select an active organization to manage billing accounts.',
    'receipt_invalid' => 'Check the reference, currency precision and remaining amount before recording this receipt.',
    'rate_unavailable' => 'Choose an enabled rate table in the account currency.',
    'currency_in_use' => 'Clear the spending limits before changing currency. Accounts with a balance or usage keep their currency.',
    'account_in_use' => 'An account with a balance or usage cannot be deleted.',
    'credit_precision' => 'Enter a credit limit with no more than two decimal places.',
    'daily_precision' => 'Enter a daily limit with no more than two decimal places.',
    'monthly_precision' => 'Enter a monthly limit with no more than two decimal places.',
    'zero_adjustment' => 'Enter a nonzero adjustment.',
    'usage_refund_conflict' => 'Check the remaining call debit and operation ID.',
    'adjustment_conflict' => 'This operation was used for a different adjustment.',
    'balance_range' => 'The adjustment exceeds the supported balance precision.',
    'ledger_mismatch' => 'The account balance differs from its ledger.',
    'extension_unavailable' => 'Choose an enabled extension in this organization.',
    'no_invoice_debits' => 'No uninvoiced call debits were posted in that period.',
    'invoice_range' => 'The draft total exceeds the supported range.',
    'invoice_legacy_overlap' => 'An existing invoice covers this period without ledger links.',
];
