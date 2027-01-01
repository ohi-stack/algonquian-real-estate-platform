<?php
// Only mounted as MU fixture on the disposable Playground server. Never deploy.
add_filter('pre_wp_mail', static function($pre,$args){file_put_contents('/evidence/http-mail.log',"fixture mail intercepted\n",FILE_APPEND); return true;},1,2);
