<?php

namespace Villermen\Toolbox;

class App
{
    private Config $config;

    private Session $session;

    private Authentication $authentication;

    private ProfileService $profileService;

    private ?Profile $authenticatedProfile = null;

    public function __construct()
    {
        chdir(__DIR__ . '/../');

        $this->config = Config::load();
        $this->session = Session::start($this->config);
        $this->profileService = new ProfileService($this->config);
        $this->authentication = new Authentication($this->config, $this->session, $this->profileService);
    }

    public function getAuthenticatedProfile(): ?Profile
    {
        if (!$this->authenticatedProfile) {
            $profileId = $this->session->get(Authentication::SESSION_KEY_PROFILE);
            $this->authenticatedProfile = ($profileId ? $this->profileService->loadProfile($profileId) : null);
        }

        return $this->authenticatedProfile;
    }

    /**
     * The token starts with the profile ID so that the profile can be found without going through all of them.
     */
    public function getProfileByMcpToken(string $token): ?Profile
    {
        // Only allow word characters because the ID ends up in a file path.
        if (!preg_match('/^(\w+)\.\w+$/D', $token, $matches)) {
            return null;
        }

        $profile = $this->profileService->loadProfile($matches[1]);
        return (hash_equals((string)$profile->getMcpTokenHash(), hash('sha256', $token)) ? $profile : null);
    }

    public function createMcpToken(Profile $profile): string
    {
        $token = sprintf('%s.%s', $profile->getId(), bin2hex(random_bytes(32)));
        $profile->setMcpTokenHash(hash('sha256', $token));
        $this->saveProfile($profile);
        return $token;
    }

    public function revokeMcpToken(Profile $profile): void
    {
        $profile->setMcpTokenHash(null);
        $this->saveProfile($profile);
    }

    public function saveProfile(Profile $profile): void
    {
        $this->profileService->saveProfile($profile);
    }

    public function authenticate(): string
    {
        return $this->authentication->authenticate();
    }

    public function logout(): string
    {
        return $this->authentication->logout();
    }

    public function createUrl(string $path, ?array $query = null): string
    {
        return $this->config->createUrl($path, $query);
    }

    public function createPath(string $path, ?array $query = null): string
    {
        return $this->config->createPath($path, $query);
    }

    // TODO: Turn into service.
    public function addFlashMessage(string $color, string $message): void
    {
        $flashMessages = $this->session->get('flashMessages') ?? [];
        $flashMessages[] = ['color' => $color, 'message' => $message];
        $this->session->set('flashMessages', $flashMessages);
    }

    /**
     * @return array{color: string, message: string}[]
     */
    public function popFlashMessages(): array
    {
        $flashMessages = $this->session->get('flashMessages') ?? [];
        $this->session->set('flashMessages', null);
        return $flashMessages;
    }

    public function renderView(string $template, array $parameters = []): string
    {
        extract($parameters);
        ob_start();
        require(sprintf('view/%s', $template));
        return ob_get_clean();
    }
}
