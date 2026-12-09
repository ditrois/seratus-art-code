<?php

namespace App\Services;

use RuntimeException;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Query\WhereQuery;

/** Narrow compatibility adapter: no native IMAP extension or mailbox flag writes. */
class InboundMailbox
{
    private ?Client $client = null;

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

        return array_map('intval', $query->search()->all());
    }

    public function getMail(int $uid): object
    {
        $message = $this->query()->getMessageByUid($uid);

        return (object) [
            'textHtml' => $message->getHTMLBody(),
            'date' => $message->getDate()->toDate()->format('Y-m-d H:i:s'),
        ];
    }

    protected function query(): WhereQuery
    {
        if (! $this->client) {
            $settings = config('seratus.mailbox');
            if (empty($settings['username']) || empty($settings['password'])) {
                throw new RuntimeException('Seratus mailbox credentials are not configured.');
            }
            $this->client = app(ClientManager::class)->make($settings);
            $this->client->connect();
        }

        return $this->client->getFolder('INBOX')->query()->leaveUnread()->setFetchFlags(false);
    }
}
