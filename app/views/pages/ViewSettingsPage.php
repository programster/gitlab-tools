<?php

/*
 * The Settings page. Before the site is set up, it's the only page that can be used, and steps through connecting to
 * GitLab (which has to pass a test) before the site's own address can be entered and everything saved. Once it's set
 * up, both can be changed. SettingsPage.ts tests and saves them through the API.
 */

use Programster\AbstractView\AbstractView;

final class ViewSettingsPage extends AbstractView
{
    private readonly bool $m_isConfigured;
    private readonly string $m_gitlabUrl;
    private readonly bool $m_allowPlainHttp;
    private readonly string $m_publicUrl;


    /**
     * @param bool $isConfigured - whether settings have been saved, rather than this being the first set up.
     *
     * @param string $gitlabUrl - the saved GitLab address, or "" if there isn't one. The saved access token is never
     * shown, or sent to the browser.
     *
     * @param bool $allowPlainHttp - whether a plain http:// GitLab address is allowed.
     *
     * @param string $publicUrl - the saved address of this site, or a suggestion for it.
     */
    public function __construct(bool $isConfigured, string $gitlabUrl, bool $allowPlainHttp, string $publicUrl)
    {
        $this->m_isConfigured = $isConfigured;
        $this->m_gitlabUrl = $gitlabUrl;
        $this->m_allowPlainHttp = $allowPlainHttp;
        $this->m_publicUrl = $publicUrl;
    }


    protected function renderContent() : void
    {
        $introduction = $this->m_isConfigured
            ? "How Gitlab Tools connects to GitLab."
            : "Welcome! Before you can use Gitlab Tools, it needs to connect to your GitLab.";

        $tokenPlaceholder = $this->m_isConfigured ? "Saved. Leave empty to keep it." : "e.g. glpat-...";
        $isFirstSetUp = $this->m_isConfigured ? "false" : "true";
?>
<?= new ViewPageHeaderPartial("Settings", $introduction); ?>
<div class="settings-page" id="settings" data-first-set-up="<?= $isFirstSetUp; ?>">
    <section class="panel">
        <div class="panel-body">
            <h2 class="panel-title">1. Connect to GitLab</h2>

            <div class="field">
                <label class="label" for="settings-gitlab-url">GitLab's address</label>
                <input
                    type="url"
                    class="input"
                    id="settings-gitlab-url"
                    placeholder="https://gitlab.example.com"
                    value="<?= htmlspecialchars($this->m_gitlabUrl); ?>"
                    autocomplete="url"
                    required
                >
            </div>

            <div class="field">
                <label class="label" for="settings-access-token">Access token</label>
                <input
                    type="password"
                    class="input"
                    id="settings-access-token"
                    placeholder="<?= htmlspecialchars($tokenPlaceholder); ?>"
                    autocomplete="off"
                >
                <p class="hint">
                    Create a personal access token in GitLab, with the <code>api</code> scope (needed to delete
                    registry images, act on pipelines and request exports), and paste it here.
                    <a href="#" id="settings-create-token-link" target="_blank" rel="noopener noreferrer" hidden>
                        Create one in your GitLab
                    </a>
                    GitLab makes tokens expire, by default within a year, so you'll need to replace it now and then.
                    For every project to be listed, it needs to be an administrator's token.
                </p>
            </div>

            <div class="field">
                <label class="check">
                    <input
                        type="checkbox"
                        id="settings-allow-plain-http"
                        <?= $this->m_allowPlainHttp ? "checked" : ""; ?>
                    >
                    <span>
                        Allow a plain <code>http://</code> address. Only for a GitLab on a trusted network, as anyone
                        who can see the traffic could read the access token.
                    </span>
                </label>
            </div>

            <div class="field">
                <div><button type="button" class="btn" id="settings-test">Test connection</button></div>
            </div>
            <div id="settings-test-result" role="status" hidden></div>
        </div>
    </section>

    <section class="panel">
        <fieldset class="panel-body" id="settings-site-step">
            <h2 class="panel-title">2. This site's address</h2>
            <div class="field">
                <label class="label" for="settings-public-url">The address GitLab can reach this site at</label>
                <input
                    type="url"
                    class="input"
                    id="settings-public-url"
                    placeholder="https://gitlab-tools.example.com"
                    value="<?= htmlspecialchars($this->m_publicUrl); ?>"
                    required
                >
                <p class="hint">
                    GitLab uploads project exports here, so it must be able to reach it. For an address on a local
                    network, your GitLab administrator may need to allow requests to the local network.
                </p>
            </div>
            <div class="field">
                <div class="toolbar">
                    <button type="button" class="btn btn-primary" id="settings-save">Save</button>
                    <span class="hint" id="settings-save-hint">Saving tests the connection again first.</span>
                </div>
            </div>
        </fieldset>
    </section>

    <div class="alert" id="settings-status" role="alert" hidden></div>
</div>
<script type="module" src="/js/SettingsPage.js"></script>
<?php
    }
}
