<?php

declare(strict_types=1);

it('does not expose the unused Resend webhook', function (): void {
    $this->postJson('/resend/webhook', ['type' => 'email.bounced'])->assertNotFound();
});
