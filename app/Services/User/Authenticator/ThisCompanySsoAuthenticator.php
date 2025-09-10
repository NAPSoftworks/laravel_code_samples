<?php

namespace App\Services\User\Authenticator;

use App\Models\User;
use App\Services\User\Authenticator\SsoTokenDecryptor\ThisCompanyTokenDecryptor;
use App\Services\User\UserAccessService;
use Illuminate\Foundation\Application;
use Illuminate\Support\Carbon;

class ThisCompanySsoAuthenticator extends Authenticator
{
    /**
     * @var int
     */
    private const TIMESTAMP_MAX_HOURS_DIFFERENCE_ALLOWED = 1;

    /**
     * @var \App\Services\User\Authenticator\SsoTokenDecryptor\ThisCompanyTokenDecryptor
     */
    protected ThisCompanyTokenDecryptor $thisCompanyTokenDecryptor;

    /**
     * @param \Illuminate\Foundation\Application $app
     * @param \App\Services\User\UserAccessService $userAccessService
     * @param \App\Services\User\Authenticator\SsoTokenDecryptor\ThisCompanyTokenDecryptor $thisCompanyTokenDecryptor
     */
    public function __construct(
        Application $app,
        UserAccessService $userAccessService,
        ThisCompanyTokenDecryptor $thisCompanyTokenDecryptor
    ) {
        parent::__construct($app, $userAccessService);

        $this->thisCompanyTokenDecryptor = $thisCompanyTokenDecryptor;
    }

    /**
     * Attempt to authenticate a user using provided credentials and client ID.
     *
     * @param string $token
     * @param int|null $clientId
     * @return string|null
     * @throws \App\Services\User\Authenticator\ClientAccessForbiddenException
     * @throws \App\Services\User\Authenticator\InvalidTokenException
     * @throws \App\Services\User\Authenticator\OutdatedTimestampException
     * @throws \App\Services\User\Authenticator\UserBlockedException
     */
    public function attempt(string $token, ?int $clientId = null): ?string
    {
        $decryptedData = $this->thisCompanyTokenDecryptor->decryptToken($token);

        if (!$this->isTimestampValid($decryptedData->timestamp())) {
            throw new OutdatedTimestampException('Given timestamp is outdated.');
        }

        /** @var \App\Models\User $user */
        $user = $this->authProvider->retrieveByCredentials([
            'email' => $decryptedData->email(),
        ]);

        return $this->validateLogin(
            $user,
            [
                'app_id' => $decryptedData->appId(),
                'email' => $decryptedData->email(),
            ],
            $clientId
        );
    }

    /**
     * @param int $timestamp
     * @return bool
     */
    private function isTimestampValid(int $timestamp): bool
    {
        $diffInHours = Carbon::parse($timestamp)->diffInHours(Carbon::now());

        return $diffInHours < self::TIMESTAMP_MAX_HOURS_DIFFERENCE_ALLOWED;
    }

    /**
     * Determine if the user is synced with the given api.
     *
     * @param mixed $user
     * @param array $credentials
     * @return bool
     */
    protected function hasValidCredentials(mixed $user, array $credentials): bool
    {
        return $user !== null && $user->sync_with_api === $credentials['app_id'];
    }
}
