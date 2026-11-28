<?php

/*
 * The cached registry images (the cached_registry_image table): every tag in the projects' container registries,
 * which the registry sync refreshes a project at a time, and the registry images page shows. See GitlabCache.
 */

use Programster\GitlabSdk\Models\RegistryTagReference;
use Programster\PgsqlLib\PgSqlConnection;

final readonly class RegistryImageCache
{
    private PgSqlConnection $m_db;


    public function __construct(PgSqlConnection $db)
    {
        $this->m_db = $db;
    }


    public static function create() : self
    {
        return new self(SiteSpecific::getDb());
    }


    /**
     * Replace a project's cached images with those it has now. Call it in a transaction (see
     * GitlabCache::runForConnection()), so the page never sees the project with only some of them.
     *
     * @param int $projectId - the project.
     *
     * @param RegistryRepositoryTagsCollection $repositories - each of its registry repositories, with its tags. If its
     * project isn't cached (e.g. it was deleted since the projects were last synced), they're left out.
     *
     * @return void
     */
    public function replaceProjectImages(int $projectId, RegistryRepositoryTagsCollection $repositories) : void
    {
        $this->m_db->query('DELETE FROM "cached_registry_image" WHERE "project_id" = $1', [$projectId]);

        $query =
            'INSERT INTO "cached_registry_image" ("project_id", "repository_id", "repository_path", "tag_name", '
            . '"location", "digest", "created_at", "total_size") '
            . 'SELECT $1, $2, $3, $4, $5, $6, $7, $8 WHERE EXISTS (SELECT 1 FROM "cached_project" WHERE "id" = $1)';

        foreach ($repositories as $repositoryTags)
        {
            $repository = $repositoryTags->getRepository();

            foreach ($repositoryTags->getTags() as $tag)
            {
                $values = [
                    $projectId,
                    $repository->getId(),
                    $repository->getPath(),
                    $tag->getName(),
                    $tag->getLocation(),
                    $tag->getDigest(),
                    $tag->getCreatedAt(),
                    $tag->getTotalSize(),
                ];

                $this->m_db->query($query, $values);
            }
        }
    }


    /**
     * Remove an image that's been deleted from GitLab.
     */
    public function delete(RegistryTagReference $tag) : void
    {
        $query =
            'DELETE FROM "cached_registry_image" WHERE "project_id" = $1 AND "repository_id" = $2 AND "tag_name" = $3';

        $this->m_db->query($query, [$tag->getProjectId(), $tag->getRepositoryId(), $tag->getTagName()]);
    }


    /**
     * Load every cached image, with the projects they're in, as the registry images page's API gives them.
     * @return array{projects: list<array<string, int|string>>, images: list<array<string, int|string|null>>}
     */
    public function loadForPage() : array
    {
        $projectsQuery =
            'SELECT "id", "name_with_namespace", "web_url" FROM "cached_project" WHERE "has_container_registry" '
            . 'AND "id" IN (SELECT "project_id" FROM "cached_registry_image") ORDER BY "name_with_namespace"';

        $projectsResult = $this->m_db->query($projectsQuery);
        $projects = [];

        while (is_array($row = pg_fetch_assoc($projectsResult)))
        {
            $projects[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name_with_namespace'],
                'web_url' => (string) $row['web_url'],
            ];
        }

        # A project whose registry has been turned off since it was synced has no images to show.
        $imagesQuery =
            'SELECT * FROM "cached_registry_image" WHERE "project_id" IN '
            . '(SELECT "id" FROM "cached_project" WHERE "has_container_registry")';

        $imagesResult = $this->m_db->query($imagesQuery);
        $images = [];
        $readNullableInt = function (?string $value) : ?int { return ($value === null) ? null : (int) $value; };

        while (is_array($row = pg_fetch_assoc($imagesResult)))
        {
            $images[] = [
                'project_id' => (int) $row['project_id'],
                'repository_id' => (int) $row['repository_id'],
                'repository_path' => (string) $row['repository_path'],
                'tag_name' => (string) $row['tag_name'],
                'location' => (string) $row['location'],
                'digest' => $row['digest'],
                'created_at' => $readNullableInt($row['created_at']),
                'total_size' => $readNullableInt($row['total_size']),
            ];
        }

        return ['projects' => $projects, 'images' => $images];
    }
}
