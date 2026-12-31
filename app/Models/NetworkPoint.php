<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Something of our own line that stands somewhere: OLT, splitter box, joint or pole. */
class NetworkPoint extends Model
{
    public const TYPES = ['splitter' => 'Splitter box', 'joint' => 'Joint', 'pole' => 'Pole', 'olt' => 'OLT'];

    protected $fillable = ['type', 'name', 'lat', 'lng', 'parent_id', 'ports', 'note'];

    protected $casts = ['lat' => 'float', 'lng' => 'float', 'parent_id' => 'integer', 'ports' => 'integer'];

    /** "Splitter box SP-12" */
    public function label(): string
    {
        return (self::TYPES[$this->type] ?? 'Box') . ' ' . $this->name;
    }

    public function mapUrl(): string
    {
        return "https://www.google.com/maps/search/?api=1&query={$this->lat},{$this->lng}";
    }
}
