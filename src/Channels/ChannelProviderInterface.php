<?php
declare(strict_types=1);

namespace App\Channels;

interface ChannelProviderInterface
{
    public function providerKey(): string;

    /**
     * @param array<string,mixed> $payload
     * @return array{ok:bool,error?:string,external_message_id?:string}
     */
    public function sendText(string $remoteChatId, string $message, array $payload = []): array;
}

