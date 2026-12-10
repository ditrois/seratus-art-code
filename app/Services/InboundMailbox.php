<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Folder;
use Webklex\PHPIMAP\Query\WhereQuery;

/** Narrow compatibility adapter: no native IMAP extension or mailbox flag writes. */
class InboundMailbox
{
    private ?Client $client = null;
    private ?Folder $inbox = null;

    public function __construct()
    {
        if (! config('seratus.integrations_enabled') || app()->environment('staging', 'testing')) {
            throw new RuntimeException('Seratus email integrations are disabled in this environment.');
        }
    }

    public function searchMailbox(string $criteria): array
    {
        preg_match_all('/\b(SINCE|SUBJECT|TEXT)\s+"([^"]*)"/', $criteria, $matches, PREG_SET_ORDER);
        $remaining = preg_replace('/\b(SINCE|SUBJECT|TEXT)\s+"[^"]*"/', '', $criteria);
        if (! $matches || trim($remaining) !== '') {
            throw new RuntimeException('Unsupported mailbox search criteria.');
        }

        $query = $this->query();
        foreach ($matches as $match) {
            $query->where($match[1], $match[2]);
        }

        return $this->observe('search', fn () => array_map('intval', $query->search()->all()));
    }

    public function getMail(int $uid): object
    {
        return $this->observe('message', function () use ($uid) {
            $message = $this->query()->getMessageByUid($uid);

            return (object) [
                'textHtml' => $message->getHTMLBody(),
                'date' => $message->getDate()->toDate()->format('Y-m-d H:i:s'),
            ];
        });
    }

    protected function query(): WhereQuery
    {
        if (! $this->client) {
            $settings = config('seratus.mailbox');
            if (empty($settings['username']) || empty($settings['password'])) {
                throw new RuntimeException('Seratus mailbox credentials are not configured.');
            }
            $this->client = app(ClientManager::class)->make($settings);
            $this->observe('connect', fn () => $this->client->connect());
        }

        // getFolder() enumerates server folders. Reuse only the Folder within
        // this adapter/connection; never reuse a mutable WhereQuery or UID list.
        $this->inbox ??= $this->observe('folder', fn () => $this->client->getFolder('INBOX')
            ?? throw new RuntimeException('Seratus INBOX is unavailable.'));

        return $this->observe('select', fn () => $this->inbox->query()->leaveUnread()->setFetchFlags(false));
    }

    protected function monotonicMilliseconds(): float
    {
        return hrtime(true) / 1_000_000;
    }

    protected function observe(string $operation, Closure $callback): mixed
    {
        $start = $this->monotonicMilliseconds();
        try {
            $result = $callback();
        } catch (Throwable $error) {
            $this->warn('Seratus IMAP operation failed.', [
                'operation' => $operation,
                'duration_ms' => max(0, (int) round($this->monotonicMilliseconds() - $start)),
                'error_type' => class_basename($error),
            ]);
            throw $error;
        }

        $duration = max(0, (int) round($this->monotonicMilliseconds() - $start));
        if ($duration >= 5_000) {
            $this->warn('Seratus IMAP operation slow.', ['operation' => $operation, 'duration_ms' => $duration]);
        }

        return $result;
    }

    private function warn(string $message, array $context): void
    {
        // No criteria, UID, host, username, password, email content or exception
        // object/message. A diagnostic failure must not fail an import itself.
        try {
            Log::warning($message, $context);
        } catch (Throwable) {
            // Preserve the original operation result/error and cursor behavior.
        }
    }
}
