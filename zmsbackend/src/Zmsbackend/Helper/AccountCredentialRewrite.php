<?php

namespace BO\Zmsbackend\Helper;

/**
 * @codeCoverageIgnore
 */
class AccountCredentialRewrite
{
    protected bool $verbose = false;

    public function __construct(bool $verbose = false)
    {
        $this->verbose = $verbose;
    }

    public function startProcessing(bool $commit): int
    {
        $query = new \BO\Zmsbackend\Useraccount\Service\Useraccount();
        $legacyRows = $query->readLegacyStoredCredentials();
        $rewritten = 0;

        foreach ($legacyRows as $row) {
            if ($this->verbose) {
                \App::$log->info('Rewriting stored account credential', [
                    'loginName' => $row['loginName'],
                ]);
            }
            if (!$commit) {
                $rewritten++;
                continue;
            }
            $entity = new \BO\Zmsentities\Useraccount([
                'id' => $row['loginName'],
                'password' => $row['password'],
            ]);
            $currentHash = (string) $entity->password;
            $entity->wrapLegacyStoredCredential();
            if ($currentHash === $entity->password) {
                continue;
            }
            if (
                $query->writeWrappedStoredCredential(
                    $row['id'],
                    $row['loginName'],
                    $currentHash,
                    (string) $entity->password
                )
            ) {
                $rewritten++;
            }
        }

        if ($this->verbose && 0 === $rewritten) {
            \App::$log->info('No remaining stored account credentials to rewrite');
        }

        return $rewritten;
    }
}
