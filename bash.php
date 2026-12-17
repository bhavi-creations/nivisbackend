<?php
$password = "nivislabs123";

$hash = password_hash($password, PASSWORD_BCRYPT);

echo $hash;
?>