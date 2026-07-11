<?php

session_start();

include("../config/auth.php");

requireRole('community_member');

header('Location: dashboard.php');
exit;
