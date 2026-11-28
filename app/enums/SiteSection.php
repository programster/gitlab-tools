<?php

/*
 * The sections of the site, each with its path, name, icon and description, which the sidebar and the home page both
 * list from here.
 */

enum SiteSection : string
{
    case HOME = "/";
    case PROJECTS = "/projects";
    case ISSUES = "/issues";
    case PIPELINES = "/pipelines";
    case REGISTRY = "/registry";
    case EXPORTS = "/exports";
    case LOGS = "/logs";
    case SETTINGS = "/settings";


    /**
     * Find the section a page is in, from its path, e.g. "/projects/5" is in PROJECTS.
     * @return SiteSection|null - the section, or null if the path isn't in any (e.g. an error page's).
     */
    public static function createFromPath(string $path) : ?self
    {
        $found = null;

        foreach (self::cases() as $section)
        {
            $isInSection = (
                   $path === $section->value
                || ($section !== self::HOME && str_starts_with($path, $section->value . "/"))
            );

            if ($found === null && $isInSection)
            {
                $found = $section;
            }
        }

        return $found;
    }


    public function getPath() : string
    {
        return $this->value;
    }


    public function getLabel() : string
    {
        return match ($this) {
            self::HOME => "Home",
            self::PROJECTS => "Projects",
            self::ISSUES => "Issues",
            self::PIPELINES => "Pipelines",
            self::REGISTRY => "Registry images",
            self::EXPORTS => "Exports",
            self::LOGS => "Logs",
            self::SETTINGS => "Settings",
        };
    }


    /**
     * What the section is for, in a sentence, for the home page.
     */
    public function getDescription() : string
    {
        return match ($this) {
            self::HOME => "An overview of the site.",
            self::PROJECTS => "Every project, to export several at once, or open one for its issues and burndown.",
            self::ISSUES => "Every issue, across all of the projects.",
            self::PIPELINES => "Pipelines in progress and finished recently, to cancel, retry and run their jobs.",
            self::REGISTRY => "Every image in the container registries, to find and delete old ones.",
            self::EXPORTS => "The project exports GitLab has uploaded, to download or delete.",
            self::LOGS => "What the site has logged, such as errors, deletions and actions.",
            self::SETTINGS => "How the site connects to GitLab.",
        };
    }


    /**
     * The section's icon, as the path data of a 24 by 24 SVG, drawn with lines rather than fills.
     */
    public function getIconPathData() : string
    {
        return match ($this) {
            self::HOME => "M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z",
            self::PROJECTS => "M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z",
            self::ISSUES => "M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 8v5M12 16.5v.01",
            self::PIPELINES => "M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6zM3 12h6M15 12h6",
            self::REGISTRY => "M21 8 12 3 3 8v8l9 5 9-5zM3 8l9 5 9-5M12 13v8",
            self::EXPORTS => "M12 3v12M7 10l5 5 5-5M4 17v3h16v-3",
            self::LOGS => "M6 3h9l5 5v13H6zM14 3v6h6M9 13h7M9 17h7",
            self::SETTINGS => "M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1M15 4v4M9 10v4M17 16v4",
        };
    }
}
