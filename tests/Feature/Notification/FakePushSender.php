<?php

namespace Tests\Feature\Notification;

use App\Modules\Notification\Contracts\PushSender;
use Throwable;

/** Pengirim palsu untuk uji: merekam pengiriman, dapat diatur menolak token atau melempar galat. */
class FakePushSender implements PushSender
{
    /** @var list<array{tokens: list<string>, title: string, body: string, data: array}> */
    public array $sent = [];

    /** @var list<string> */
    public array $invalid = [];

    public ?Throwable $throw = null;

    public function send(array $tokens, string $title, string $body, array $data = []): array
    {
        if ($this->throw !== null) {
            throw $this->throw;
        }

        $this->sent[] = compact('tokens', 'title', 'body', 'data');

        return $this->invalid;
    }
}
