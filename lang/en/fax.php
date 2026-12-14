<?php

return [
    'duplicate' => 'This document is pending or was just submitted to this destination. Check the outbox before retrying.',
    'route_unavailable' => 'No permitted fax route for this number. Check the gateway, caller ID and outbound policy.',
    'tenant' => 'Select an active organization to manage fax inboxes.',
    'storage_unavailable' => 'Fax storage is unavailable.',
    'pdf_unavailable' => 'PDF conversion is unavailable.',
    'outbox_unavailable' => 'Fax sending is unavailable.',
    'extension_unavailable' => 'Select an enabled local extension without forwarding.',
    'invalid_pdf' => 'Upload a readable PDF with no more than 50 pages.',
    'retry_unavailable' => 'This fax cannot be retried in its current state.',
    'email_unavailable' => 'Fax email notices are unavailable.',
    'email_subject' => 'New fax received',
    'email_body' => 'A fax arrived in an inbox you follow. Sign in to NEXVARY CX Cloud to view it.',
];
