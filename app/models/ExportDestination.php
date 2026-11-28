<?php

/*
 * Where a project's export would be uploaded to, and whether GitLab could reach it, for the project's page to say
 * before its Export button is used.
 */

final readonly class ExportDestination
{
    private string $m_siteUrl;
    private string $m_fileName;
    private bool $m_isReachableByGitlab;


    /**
     * @param string $siteUrl - this site's address, which GitLab uploads to, e.g. "https://gitlab-tools.example.com".
     * @param string $fileName - where the export is saved on this site, e.g. "/exports/5.tar.gz".
     * @param bool $isReachableByGitlab - whether GitLab's server could reach $siteUrl (e.g. not if it's localhost).
     */
    public function __construct(string $siteUrl, string $fileName, bool $isReachableByGitlab)
    {
        $this->m_siteUrl = $siteUrl;
        $this->m_fileName = $fileName;
        $this->m_isReachableByGitlab = $isReachableByGitlab;
    }


    # Accessors
    public function getSiteUrl() : string { return $this->m_siteUrl; }
    public function getFileName() : string { return $this->m_fileName; }
    public function isReachableByGitlab() : bool { return $this->m_isReachableByGitlab; }
}
