<?php
Schema::table('users', fn ($t) => $t->string('name', 100)->change());
