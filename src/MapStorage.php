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
use JsonException;
use pocketmine\color\Color;
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use pocketmine\network\mcpe\protocol\types\MapImage;
use ref\api\mapmanager\map\MapMarker;
use ref\api\mapmanager\map\StaticMap;
use RuntimeException;
use Throwable;
use TypeError;
use ValueError;

/**
 * Saves static maps as one JSON file per map id, so maps survive a server restart.
 * The pixels are stored as zlib compressed RGBA bytes in base64.
 */
final class MapStorage{
    public function __construct(private readonly string $directory){
        if(!is_dir($directory) && !@mkdir($directory, 0777, true) && !is_dir($directory)){
            throw new RuntimeException("Could not create the map directory $directory");
        }
    }

    public function getDirectory() : string{
        return $this->directory;
    }

    private function getPath(int $id) : string{
        return $this->directory . DIRECTORY_SEPARATOR . $id . ".json";
    }

    public function save(StaticMap $map) : void{
        $image = $map->getImage();
        $rgba = "";
        foreach($image->getPixels() as $row){
            foreach($row as $color){
                $rgba .= pack("N", $color->toRGBA());
            }
        }

        $markers = [];
        foreach($map->getMarkers() as $marker){
            $markers[] = [
                "icon" => $marker->icon,
                "x" => $marker->x,
                "y" => $marker->y,
                "rotation" => $marker->rotation,
                "color" => $marker->color?->toRGBA()
            ];
        }

        $origin = $map->getOrigin();
        $data = [
            "id" => $map->getId(),
            "scale" => $map->getScale(),
            "origin" => [$origin->getX(), $origin->getY(), $origin->getZ()],
            "locked" => $map->isLocked(),
            "width" => $image->getWidth(),
            "height" => $image->getHeight(),
            "pixels" => base64_encode(zlib_encode($rgba, ZLIB_ENCODING_DEFLATE)),
            "markers" => $markers
        ];

        $path = $this->getPath($map->getId());
        if(file_put_contents($path, json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)) === false){
            throw new RuntimeException("Could not write the map file $path");
        }
    }

    public function delete(int $id) : void{
        $path = $this->getPath($id);
        if(is_file($path)){
            @unlink($path);
        }
    }

    /**
     * Loads every saved map. A broken file is skipped and reported through $onError.
     *
     * @param (Closure(string $path, Throwable $error) : void)|null $onError
     *
     * @return StaticMap[]
     */
    public function loadAll(?Closure $onError = null) : array{
        $maps = [];
        foreach(glob($this->directory . DIRECTORY_SEPARATOR . "*.json") ?: [] as $path){
            try{
                $maps[] = $this->load($path);
            }catch(JsonException|RuntimeException|TypeError|ValueError $e){
                if($onError !== null){
                    $onError($path, $e);
                }
            }
        }
        return $maps;
    }

    /** @throws JsonException|RuntimeException */
    public function load(string $path) : StaticMap{
        $contents = file_get_contents($path);
        if($contents === false){
            throw new RuntimeException("Could not read the map file $path");
        }
        $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        if(!is_array($data)){
            throw new RuntimeException("The map file $path is not a JSON object");
        }

        $width = (int) $data["width"];
        $height = (int) $data["height"];
        $rgba = zlib_decode(base64_decode((string) $data["pixels"], true) ?: "");
        if($rgba === false || strlen($rgba) !== $width * $height * 4){
            throw new RuntimeException("The pixels of the map file $path do not match its size {$width}x$height");
        }
        $values = array_values(unpack("N*", $rgba) ?: []);
        $pixels = [];
        for($y = 0; $y < $height; ++$y){
            for($x = 0; $x < $width; ++$x){
                $pixels[$y][$x] = Color::fromRGBA($values[$y * $width + $x]);
            }
        }

        $map = new StaticMap((int) $data["id"], new MapImage($pixels));
        $map->setScale((int) ($data["scale"] ?? 0), false);
        [$x, $y, $z] = $data["origin"] ?? [0, 0, 0];
        $map->setOrigin(new BlockPosition((int) $x, (int) $y, (int) $z), false);
        $map->setLocked((bool) ($data["locked"] ?? false), false);

        $markers = [];
        foreach($data["markers"] ?? [] as $marker){
            $markers[] = new MapMarker(
                (int) $marker["icon"],
                (float) $marker["x"],
                (float) $marker["y"],
                (float) $marker["rotation"],
                isset($marker["color"]) ? Color::fromRGBA((int) $marker["color"]) : null
            );
        }
        $map->setMarkers($markers, false);
        $map->setDirty(false);
        return $map;
    }
}
