<?php

/*
 | If mateusjunges/laravel-trackable-jobs ever blocks an upgrade because it has
 | not caught up with a new Laravel or PHP version yet, have a look at
 | https://github.com/DirectoryTree/Progress as a possible replacement.
 */
return [
    /*
     | The table where the tracked jobs will be stored.
     | By default, it's called 'tracked_jobs'.
     */
    'tables' => [
        'tracked_jobs' => 'tracked_jobs',
    ],

    /*
     | Determine weather you are using uuid or not.
     */
    'using_uuid' => false,

    /*
     | This config determine how old your (in days) models should be before they get pruned.
     | If null, it will not delete any models.
     */
    'prunable_after' => null,
];
