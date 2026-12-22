<?php

namespace WebBlocks\Cms\Support\Revisions;

/** Internal rollback signal: an expired admission cannot be renewed by an old step. */
final class RevisionMaintenanceExpired extends \RuntimeException {}
