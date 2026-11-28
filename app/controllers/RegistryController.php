<?php

/*
 * The registry images page, and the API endpoints its script uses to list the images (from the cache, which a worker
 * syncs from GitLab every so often, or when asked to), ask for a sync now, and delete the selected images.
 */

use Programster\GitlabSdk\Collections\RegistryTagReferenceCollection;
use Programster\GitlabSdk\Exceptions\ExceptionGitlabRequestFailed;
use Programster\GitlabSdk\Exceptions\ExceptionInvalidArgument;
use Programster\GitlabSdk\Models\RegistryTagReference;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;

final class RegistryController extends AbstractSlimController
{
    # The most images one delete request may ask for, so a request can't run for too long. The page sends them in
    # smaller batches than this, to show its progress.
    private const int MAX_IMAGES_PER_DELETE = 100;


    public static function registerWebRoutes(App $app) : void
    {
        $handleImagesPage = function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) : ResponseInterface {
            $controller = new RegistryController($request, $response, []);
            return $controller->handleImagesPage();
        };

        $app->get('/registry', $handleImagesPage);
    }


    public static function registerApiRoutes(App $app) : void
    {
        $handleListImages = function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) : ResponseInterface {
            $controller = new RegistryController($request, $response, []);
            return $controller->handleListImages();
        };

        $handleRequestSync = function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) : ResponseInterface {
            $controller = new RegistryController($request, $response, []);
            return $controller->handleRequestSync();
        };

        $handleDeleteImages = function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) : ResponseInterface {
            $controller = new RegistryController($request, $response, []);
            return $controller->handleDeleteImages();
        };

        # Every cached registry image, with its details, the projects they're in, and how up to date the cache is.
        $app->get('/api/registry/images', $handleListImages);

        # Ask for the images to be synced from GitLab now. Sent as JSON, with an empty object as the body.
        $app->post('/api/registry/sync', $handleRequestSync);

        # Delete registry images (tags), sent as JSON: { "images": [{ "project_id", "repository_id", "tag_name" }] }.
        $app->post('/api/registry/images/delete', $handleDeleteImages);
    }


    private function handleImagesPage() : ResponseInterface
    {
        $page = new ViewTemplateHtmlShell(new ViewRegistryImagesPage(), "Registry images", "/registry");
        return SlimLib::createHtmlResponse($this->m_response, $page);
    }


    /**
     * List every cached image, with the projects they're in, and how the registry sync is getting on.
     */
    private function handleListImages() : ResponseInterface
    {
        $responseData = [
            ...RegistryImageCache::create()->loadForPage(),
            'sync' => SyncStatusRepository::create()->load(SyncKind::REGISTRY)->toApiData(),
        ];

        return SlimLib::createJsonResponse($this->m_response, $responseData);
    }


    /**
     * Ask the worker to sync the images from GitLab now, ahead of the next one that's due.
     * @throws ExceptionForbiddenRequest - if the request isn't JSON from this site's own pages.
     */
    private function handleRequestSync() : ResponseInterface
    {
        RequestGuard::assertSameOriginJson($this->m_request);
        $requester = new SyncRequester(SiteSpecific::getTaskQueue());
        $requester->requestSync(SyncKind::REGISTRY, SyncPriority::REQUESTED);
        $responseData = ['sync' => SyncStatusRepository::create()->load(SyncKind::REGISTRY)->toApiData()];
        return SlimLib::createJsonResponse($this->m_response, $responseData);
    }


    /**
     * Delete images (tags), reporting the result of each, so one GitLab refuses (e.g. a protected tag) doesn't stop
     * the others from being deleted.
     *
     * @throws ExceptionForbiddenRequest - if the request isn't JSON from this site's own pages.
     * @throws ExceptionInvalidRequest - if the request doesn't list the images properly.
     */
    private function handleDeleteImages() : ResponseInterface
    {
        RequestGuard::assertSameOriginJson($this->m_request);
        $gitlab = SiteSpecific::getGitlabClient();
        $gitlabUrl = SiteSpecific::getSettings()->getGitlabConnection()->getGitlabUrl();
        $imageCache = RegistryImageCache::create();
        $logger = SiteSpecific::getLogger();
        $results = [];

        foreach ($this->readImagesToDelete() as $tag)
        {
            $deleted = true;
            $message = "Deleted.";

            try
            {
                $gitlab->deleteRegistryTag($tag);
            }
            catch (ExceptionGitlabRequestFailed $exception)
            {
                $httpStatus = $exception->getHttpStatus();
                $deleted = ($httpStatus === 404);

                $message = match ($httpStatus) {
                    404 => "It had already been deleted.",
                    403 => "GitLab refused, so it may be a protected tag, or the token may need the api scope.",
                    default => $exception->getMessage(),
                };
            }

            $logContext = [
                'project_id' => $tag->getProjectId(),
                'repository_id' => $tag->getRepositoryId(),
                'tag_name' => $tag->getTagName(),
                'result' => $message,
            ];

            if ($deleted)
            {
                $removeFromCache = function () use ($imageCache, $tag) : void { $imageCache->delete($tag); };
                GitlabCache::create()->runForConnection($gitlabUrl, $removeFromCache);
                $logger->info("Deleted registry image tag {$tag->getTagName()}", $logContext);
            }
            else
            {
                $logger->warning("Couldn't delete registry image tag {$tag->getTagName()}", $logContext);
            }

            $results[] = [
                'project_id' => $tag->getProjectId(),
                'repository_id' => $tag->getRepositoryId(),
                'tag_name' => $tag->getTagName(),
                'deleted' => $deleted,
                'message' => $message,
            ];
        }

        return SlimLib::createJsonResponse($this->m_response, ['results' => $results]);
    }


    /**
     * Read the images to delete from the request's JSON body.
     * @throws ExceptionInvalidRequest - if it isn't valid JSON, or doesn't list between 1 and 100 valid images.
     */
    private function readImagesToDelete() : RegistryTagReferenceCollection
    {
        $images = $this->readJsonBody()['images'] ?? null;

        if (!is_array($images) || !array_is_list($images) || count($images) === 0)
        {
            $message = "The request must list the images to delete, in \"images\".";
            throw new ExceptionInvalidRequest($message, ErrorCodeEnum::MISSING_IMAGES);
        }

        if (count($images) > self::MAX_IMAGES_PER_DELETE)
        {
            $message = "Only " . self::MAX_IMAGES_PER_DELETE . " images can be deleted per request.";
            throw new ExceptionInvalidRequest($message, ErrorCodeEnum::TOO_MANY_IMAGES);
        }

        $tags = [];

        foreach ($images as $image)
        {
            $tags[] = self::createTagReference($image);
        }

        return new RegistryTagReferenceCollection(...$tags);
    }


    /**
     * @throws ExceptionInvalidRequest - if the image isn't an object with a valid project ID, repository ID and tag.
     */
    private static function createTagReference(mixed $image) : RegistryTagReference
    {
        $projectId = is_array($image) ? ($image['project_id'] ?? null) : null;
        $repositoryId = is_array($image) ? ($image['repository_id'] ?? null) : null;
        $tagName = is_array($image) ? ($image['tag_name'] ?? null) : null;

        if (!is_int($projectId) || !is_int($repositoryId) || !is_string($tagName))
        {
            $message = "Each image must have an integer project_id and repository_id, and a tag_name.";
            throw new ExceptionInvalidRequest($message, ErrorCodeEnum::INVALID_IMAGE);
        }

        try
        {
            $reference = new RegistryTagReference($projectId, $repositoryId, $tagName);
        }
        catch (ExceptionInvalidArgument $exception)
        {
            throw new ExceptionInvalidRequest($exception->getMessage(), ErrorCodeEnum::INVALID_IMAGE);
        }

        return $reference;
    }
}
