<?php

namespace App\Support\Tree;

/**
 * A configurable hierarchy level (organizational or process). Placement rules are data.
 */
interface TreeLevel
{
    public function canBeChildOf(?self $parent): bool;

    public function displayName(): string;
}
