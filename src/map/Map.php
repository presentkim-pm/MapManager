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
 * @noinspection PhpDocSignatureIsNotCompleteInspection
 */

declare(strict_types=1);

namespace ref\api\mapmanager\map;

use InvalidArgumentException;
use pocketmine\color\Color;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\ClientboundMapItemDataPacket;
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use pocketmine\network\mcpe\protocol\types\MapDecoration;
use pocketmine\network\mcpe\protocol\types\MapImage;
use pocketmine\network\mcpe\protocol\types\MapTrackedObject;

use function array_values;
use function max;
use function min;
use function spl_object_id;

abstract class Map{
    public const MIN_SCALE = 0;
    public const MAX_SCALE = 4;

    /** @var array<int, NetworkSession> */
    protected array $listeners = [];

    /** @var array<MapMarker> */
    protected array $markers = [];

    /** 0 is 1:1 (one block per pixel), each step doubles the blocks per pixel up to 4 (1:16) */
    protected int $scale = self::MIN_SCALE;

    /** World position of the map center, which the client uses to place markers that follow the world */
    protected BlockPosition $origin;

    protected bool $locked = false;

    /** Whether the map manager saves this map to disk, so it survives a restart */
    protected bool $persistent = true;

    /** Whether the map changed since it was last saved */
    protected bool $dirty = true;

    protected function __construct(private readonly int $id){
        $this->origin = new BlockPosition(0, 0, 0);
    }

    final public function getId() : int{
        return $this->id;
    }

    final public function getScale() : int{
        return $this->scale;
    }

    /** @throws InvalidArgumentException if the scale is out of range of 0 to 4 */
    final public function setScale(int $scale, bool $sendUpdate = true) : void{
        if($scale < self::MIN_SCALE || $scale > self::MAX_SCALE){
            throw new InvalidArgumentException("Scale must be in range " . self::MIN_SCALE . " to " . self::MAX_SCALE . ", $scale given");
        }
        $this->scale = $scale;
        $this->markDirty();
        if($sendUpdate){
            $this->broadcastImage();
        }
    }

    final public function getOrigin() : BlockPosition{
        return $this->origin;
    }

    final public function setOrigin(BlockPosition $origin, bool $sendUpdate = true) : void{
        $this->origin = $origin;
        $this->markDirty();
        if($sendUpdate){
            $this->broadcastImage();
        }
    }

    final public function isLocked() : bool{
        return $this->locked;
    }

    /** A locked map shows the lock icon on the client, as a map locked in a cartography table */
    final public function setLocked(bool $locked, bool $sendUpdate = true) : void{
        $this->locked = $locked;
        $this->markDirty();
        if($sendUpdate){
            $this->broadcastImage();
        }
    }

    final public function isPersistent() : bool{
        return $this->persistent;
    }

    /** Set false for a temporary map that should not be saved to disk */
    final public function setPersistent(bool $persistent) : void{
        $this->persistent = $persistent;
    }

    /** @internal */
    final public function isDirty() : bool{
        return $this->dirty;
    }

    /** @internal */
    final public function setDirty(bool $dirty) : void{
        $this->dirty = $dirty;
    }

    final protected function markDirty() : void{
        $this->dirty = true;
    }

    abstract public function getImage(NetworkSession|null $session = null) : MapImage;

    public function setImage(MapImage $mapImage, bool $sendUpdate = true) : void{ }

    public function updateImage(MapImage $mapImage, int $xOffset = 0, int $yOffset = 0) : void{ }

    /** @return NetworkSession[] */
    final public function getListeners() : array{
        return array_values($this->listeners);
    }

    /** @param NetworkSession[] $listeners */
    final public function setListeners(array $listeners = []) : void{
        $this->listeners = [];
        foreach($listeners as $session){
            $this->listeners[spl_object_id($session)] = $session;
        }
    }

    /** @internal */
    final public function addListener(NetworkSession $session) : void{
        $this->listeners[spl_object_id($session)] = $session;
    }

    /** @internal */
    final public function removeListener(NetworkSession $session) : void{
        unset($this->listeners[spl_object_id($session)]);
    }

    /** @return MapMarker[] */
    final public function getMarkers() : array{
        return array_values($this->markers);
    }

    /** @param $markers MapMarker[] */
    final public function setMarkers(array $markers = [], bool $sendUpdate = true) : void{
        $this->markers = [];
        foreach($markers as $marker){
            $this->markers[spl_object_id($marker)] = $marker;
        }
        $this->markDirty();
        if($sendUpdate){
            $this->broadcastMarkers();
        }
    }

    final public function addMarker(MapMarker $marker, bool $sendUpdate = true) : void{
        $this->markers[spl_object_id($marker)] = $marker;
        $this->markDirty();
        if($sendUpdate){
            $this->broadcastMarkers();
        }
    }

    final public function removeMarker(MapMarker $marker, bool $sendUpdate = true) : void{
        unset($this->markers[spl_object_id($marker)]);
        $this->markDirty();
        if($sendUpdate){
            $this->broadcastMarkers();
        }
    }

    /**  @param NetworkSession[]|null $listeners */
    final public function broadcastMarkers(?array $listeners = null) : void{
        if($listeners === null){
            $listeners = $this->listeners;
        }
        foreach($listeners as $session){
            $this->sendMarkers($session);
        }
    }

    private function createPacket() : ClientboundMapItemDataPacket{
        $pk = new ClientboundMapItemDataPacket();
        $pk->mapId = $this->getId();
        $pk->origin = $this->origin;
        $pk->scale = $this->scale;
        $pk->isLocked = $this->locked;
        return $pk;
    }

    final public function sendMarkers(NetworkSession $session) : void{
        $pk = $this->createPacket();
        // Always send the (possibly empty) lists, because a missing list leaves the markers of the client untouched
        $pk->decorations = [];
        $pk->trackedEntities = [];
        foreach($this->markers as $hashId => $marker){
            $pk->decorations[] = new MapDecoration(
                $marker->icon,
                ((int) ($marker->rotation / 22.5)) & 0xf,
                ((int) max(-128, min(127, $marker->x * 2 - 128))) & 0xff,
                ((int) max(-128, min(127, $marker->y * 2 - 128))) & 0xff,
                "",
                $marker->color ?? new Color(255, 255, 255)
            );
            $tracking = new MapTrackedObject();
            $tracking->type = MapTrackedObject::TYPE_ENTITY;
            $tracking->actorUniqueId = $hashId;
            $pk->trackedEntities[] = $tracking;
        }
        $session->sendDataPacket($pk);
    }

    /**  @param NetworkSession[]|null $listeners */
    final public function broadcastImage(MapImage|null $mapImage = null, int $xOffset = 0, int $yOffset = 0, ?array $listeners = null) : void{
        if($listeners === null){
            $listeners = $this->listeners;
        }
        foreach($listeners as $session){
            $this->sendImage($session, $mapImage, $xOffset, $yOffset);
        }
    }

    final public function sendImage(NetworkSession $session, MapImage|null $mapImage = null, int $xOffset = 0, int $yOffset = 0) : void{
        $pk = $this->createPacket();
        $pk->colors = $mapImage ?? $this->getImage($session);
        $pk->xOffset = $xOffset;
        $pk->yOffset = $yOffset;
        $session->sendDataPacket($pk);

        $this->addListener($session);
    }

    final public function sendDeco(NetworkSession $session, int $icon, int $rotation, int $xOffset, int $yOffset, string $label, Color $color) : void{
        $pk = $this->createPacket();
        // The wire format holds the offsets as bytes, so negative offsets are written in two's complement
        $pk->decorations = [new MapDecoration($icon, $rotation & 0xff, $xOffset & 0xff, $yOffset & 0xff, $label, $color)];
        $session->sendDataPacket($pk);

        $this->addListener($session);
    }
}