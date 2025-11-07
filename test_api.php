<?php
$url = "https://generativelanguage.googleapis.com";
$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$response = curl_exec($ch);

if(curl_errno($ch)){
    echo "CURL BLOCKED ❌ - " . curl_error($ch);
} else {
    echo "CURL OK ✅";
}

curl_close($ch);
?>
