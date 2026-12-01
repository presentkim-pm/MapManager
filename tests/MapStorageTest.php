<?php

declare(strict_types=1);

namespace ref\api\mapmanager\tests;

use pocketmine\color\Color;
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use PHPUnit\Framework\TestCase;
use ref\api\mapmanager\map\MapMarker;
use ref\api\mapmanager\map\StaticMap;
use ref\api\mapmanager\MapStorage;
use ref\api\mapmanager\utils\MapImageUtils;

final class MapStorageTest extends TestCase{

    public function testSaveAndLoadKeepsEverything() : void{
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "mapmanager-" . bin2hex(random_bytes(4));
        $storage = new MapStorage($directory);

        $map = new StaticMap(PHP_INT_MAX, MapImageUtils::fromOneColor(new Color(10, 20, 30, 40), 3, 2));
        $map->updateImage(MapImageUtils::fromOneColor(new Color(255, 0, 0), 1, 1), 2, 1);
        $map->setScale(3, false);
        $map->setOrigin(new BlockPosition(-100, 64, 200), false);
        $map->setLocked(true, false);
        $map->addMarker(new MapMarker(MapMarker::ICON_X, 1.5, 2, 90, new Color(1, 2, 3)), false);
        $storage->save($map);

        $maps = $storage->loadAll(static fn(string $path, \Throwable $e) => self::fail($e->getMessage()));
        self::assertCount(1, $maps);
        $loaded = $maps[0];
        self::assertSame(PHP_INT_MAX, $loaded->getId());
        self::assertSame(3, $loaded->getScale());
        self::assertTrue($loaded->getOrigin()->equals(new BlockPosition(-100, 64, 200)));
        self::assertTrue($loaded->isLocked());
        self::assertFalse($loaded->isDirty());
        self::assertEquals($map->getImage()->getPixels(), $loaded->getImage()->getPixels());
        self::assertEquals($map->getMarkers(), $loaded->getMarkers());

        $storage->delete(PHP_INT_MAX);
        self::assertCount(0, $storage->loadAll());
        rmdir($directory);
    }
}
