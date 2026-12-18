<?php

use WebBlocks\Cms\Tests\Support\BrowserFixtureServer;

require dirname(__DIR__, 2).'/vendor/autoload.php';

BrowserFixtureServer::run(isset($_GET['recovery']) ? 'sidebar-recovery' : 'sidebar');
