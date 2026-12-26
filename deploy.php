<?php

namespace Deployer;

require 'recipe/symfony.php';
require 'contrib/npm.php';

// Hosts
import('hosts.yml');

desc('Write the list of API routes the web app reads as a static file');
task('js-routing:dump', function () {
    run('cd {{release_path}} && {{bin/console}} fos:js-routing:dump {{console_options}}');
});

after('deploy:cache:clear', 'js-routing:dump');

desc('Print when the deploy finished');
task('deploy:date', function () {
    info('deployed on ' . runLocally('date "+%Y-%m-%d %H:%M:%S %Z"'));
})->hidden();

after('deploy:success', 'deploy:date');
