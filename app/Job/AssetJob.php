<?php

declare(strict_types=1);

namespace App\Job;

use App\Server\Aivideo\AssetLibraryServer;
use App\Server\Aivideo\AssetServer;
use Hyperf\AsyncQueue\Annotation\AsyncQueueMessage;
use Hyperf\Di\Annotation\Inject;
use Psr\Container\ContainerInterface;

class AssetJob
{
    #[Inject]
    protected ContainerInterface $container;

    #[AsyncQueueMessage(pool: 'aiwork_asset', delay: 0)]
    public function sync(int $assetid): void
    {
        $this->container->get(AssetServer::class)->sync($assetid);
    }

    #[AsyncQueueMessage(pool: 'aiwork_asset', delay: 0)]
    public function archive(int $archiveId): void
    {
        $this->container->get(AssetLibraryServer::class)->processArchive($archiveId);
    }
}
