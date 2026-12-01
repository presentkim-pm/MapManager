<?php

/**            __   _____
 *  _ __ ___ / _| |_   _|__  __ _ _ __ ___
 * | '__/ _ \ |_    | |/ _ \/ _` | '_ ` _ \
 * | | |  __/  _|   | |  __/ (_| | | | | | |
 * |_|  \___|_|     |_|\___|\__,_|_| |_| |_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author  ref-team
 * @link    https://github.com/refteams
 *
 *  &   ／l、
 *    （ﾟ､ ｡ ７
 *   　\、ﾞ ~ヽ   *
 *   　じしf_, )ノ
 *
 * @noinspection PhpUnused
 */

declare(strict_types=1);

namespace ref\api\mapmanager;

use Closure;
use InvalidArgumentException;
use pocketmine\color\Color;
use pocketmine\network\mcpe\protocol\types\MapImage;
use pocketmine\utils\SingletonTrait;
use ref\api\mapmanager\map\Map;
use ref\api\mapmanager\map\StaticMap;
use ref\api\mapmanager\utils\MapImageUtils;
use Throwable;

use function random_int;

final class MapManager{
    use SingletonTrait;

    /** @var array<int, Map> */
    private array $maps = [];

    private Map $fallbackMap;

    private ?MapStorage $storage = null;

    /**
     * Ids of the maps that were loaded from disk and not registered again since.
     * A plugin registering such an id replaces the loaded map without $force.
     *
     * @var array<int, true>
     */
    private array $restored = [];

    private function __construct(){
        $this->fallbackMap = new StaticMap(0, MapImageUtils::fromOneColor(new Color(0, 0, 0, 0), 1, 1));
    }

    /**
     * Register the given map to map manager.
     *
     * @param bool $force Whether to override existing registrations
     *
     * @throws InvalidArgumentException if attempted to override an already-registered map ID without specifying the $force parameter.
     */
    public function register(Map $map, bool $force = false) : void{
        $id = $map->getId();
        if(isset($this->maps[$id])){
            if($force || isset($this->restored[$id])){
                $map->setListeners($this->maps[$id]->getListeners());
            }else{
                throw new InvalidArgumentException("Map registration $id conflicts with an existing map");
            }
        }
        unset($this->restored[$id]);
        $this->maps[$id] = $map;
        $map->setDirty(true);
        $map->broadcastImage();
    }

    /**
     * Register the given map ID and map image to map manager.
     * It automatically create StaticMap instance amd register that.
     *
     * @param bool $force Whether to override existing registrations
     *
     * @throws InvalidArgumentException if attempted to override an already-registered map ID without specifying the $force parameter.
     */
    public function registerFrom(int $mapId, MapImage $map, bool $force = false) : void{
        $this->register(new StaticMap($mapId, $map), $force);
    }

    /**
     * Unregister the given map to map manager.
     *
     * @param bool $clear Whether to remove map data from map listeners
     */
    public function unregister(int $id, bool $clear = true) : void{
        if(isset($this->maps[$id])){
            if($clear){
                $this->maps[$id]->broadcastImage(MapImageUtils::fromOneColor(new Color(0, 0, 0, 0), 128, 128));
            }
            unset($this->maps[$id], $this->restored[$id]);
            $this->storage?->delete($id);
        }
    }

    public function getStorage() : ?MapStorage{
        return $this->storage;
    }

    /**
     * Sets the storage that keeps maps over restarts, and registers every map saved in it.
     * Called by the plugin on enable with the `maps` directory in its data folder.
     *
     * @param (Closure(string $path, Throwable $error) : void)|null $onError
     */
    public function setStorage(?MapStorage $storage, ?Closure $onError = null) : void{
        $this->storage = $storage;
        if($storage === null){
            return;
        }
        foreach($storage->loadAll($onError) as $map){
            $id = $map->getId();
            if(!isset($this->maps[$id])){
                $this->maps[$id] = $map;
                $this->restored[$id] = true;
            }
        }
    }

    /**
     * Saves every persistent static map that changed since it was last saved.
     * Dynamic maps are drawn by their plugin, so they are never saved.
     *
     * @return int The number of saved maps
     */
    public function save() : int{
        if($this->storage === null){
            return 0;
        }
        $count = 0;
        foreach($this->maps as $map){
            if($map instanceof StaticMap && $map->isPersistent() && $map->isDirty()){
                $this->storage->save($map);
                $map->setDirty(false);
                ++$count;
            }
        }
        return $count;
    }

    /** Returns whether a specified map ID is already registered in the map manager. */
    public function isRegistered(int $id) : bool{
        return isset($this->maps[$id]);
    }

    /**
     * Returns the map
     *   if the specified map ID is already registered in the map manager.
     *   Otherwise, returns the fallback map.
     */
    public function get(int $id) : Map{
        return $this->maps[$id] ?? $this->fallbackMap;
    }

    /**
     * Returns the map
     *   if the specified map ID is already registered in the map manager.
     *   Otherwise, returns null.
     */
    public function getOrNull(int $id) : ?Map{
        return $this->maps[$id] ?? null;
    }

    /** @return Map[] */
    public function getAllMap() : array{
        return array_values($this->maps);
    }

    public static function nextId() : int{
        $instance = self::getInstance();
        while(true){
            $nextId = random_int(1, PHP_INT_MAX);
            if(!$instance->isRegistered($nextId)){
                return $nextId;
            }
        }
    }
}