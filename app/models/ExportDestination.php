<?php

/*
 * Where a project's export would be uploaded to, and whether GitLab could reach it, for the pages to say before an
 * export is asked for.
 */

final readonly class ExportDestination
{
    private string $m_siteUrl;
    private bool $m_isReachableByGitlab;


    /**
     * @param string $siteUrl - this site's address, which GitLab uploads to, e.g. "https://gitlab-tools.example.com".
     * @param bool $isReachableByGitlab - whether GitLab's server could reach $siteUrl (e.g. not if it's localhost).
     */
    public function __construct(string $siteUrl, bool $isReachableByGitlab)
    {
        $this->m_siteUrl = $siteUrl;
        $this->m_isReachableByGitlab = $isReachableByGitlab;
    }


    # Accessors
    public function getSiteUrl() : string { return $this->m_siteUrl; }
    public function isReachableByGitlab() : bool { return $this->m_isReachableByGitlab; }
}
