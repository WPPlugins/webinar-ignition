<?php
$vsdkassets = WEBINARIGNITION_URL . 'vendor/videosdk/v1';
$parsed_url = parse_url($vsdkassets);
$relative_path = $parsed_url['path'];
?>
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width,initial-scale=1"/>
    <meta name="theme-color" content="#000000"/>
    <meta name="description" content="VideoSDK meetings ui project"/>
    <title>VideoSDK RTC</title>
    <link rel="apple-touch-icon" sizes="57x57" href="<?php echo $vsdkassets; ?>/apple-icon-57x57.png"/>
    <link rel="apple-touch-icon" sizes="60x60" href="<?php echo $vsdkassets; ?>/apple-icon-60x60.png"/>
    <link rel="apple-touch-icon" sizes="72x72" href="<?php echo $vsdkassets; ?>/apple-icon-72x72.png"/>
    <link rel="apple-touch-icon" sizes="76x76" href="<?php echo $vsdkassets; ?>/apple-icon-76x76.png"/>
    <link rel="apple-touch-icon" sizes="114x114" href="<?php echo $vsdkassets; ?>/apple-icon-114x114.png"/>
    <link rel="apple-touch-icon" sizes="120x120" href="<?php echo $vsdkassets; ?>/apple-icon-120x120.png"/>
    <link rel="apple-touch-icon" sizes="144x144" href="<?php echo $vsdkassets; ?>/apple-icon-144x144.png"/>
    <link rel="apple-touch-icon" sizes="152x152" href="<?php echo $vsdkassets; ?>/apple-icon-152x152.png"/>
    <link rel="apple-touch-icon" sizes="180x180" href="<?php echo $vsdkassets; ?>/apple-icon-180x180.png"/>
    <link rel="icon" type="image/png" sizes="192x192" href="<?php echo $vsdkassets; ?>/android-icon-192x192.png"/>
    <link rel="icon" type="image/png" sizes="32x32" href="<?php echo $vsdkassets; ?>/favicon-32x32.png"/>
    <link rel="icon" type="image/png" sizes="96x96" href="<?php echo $vsdkassets; ?>/favicon-96x96.png"/>
    <link rel="icon" type="image/png" sizes="16x16" href="<?php echo $vsdkassets; ?>/favicon-16x16.png"/>
    <link rel="manifest" href="<?php echo $vsdkassets; ?>/manifest.json"/>
    <meta name="msapplication-TileColor" content="#ffffff"/>
    <meta name="msapplication-TileImage" content="<?php echo $vsdkassets; ?>/ms-icon-144x144.png"/>
    <script>
        window.asset_path = ".<?php echo $relative_path; ?>/";
    </script>
    <script defer="defer" src="<?php echo $vsdkassets; ?>/static/js/main.js?v=0.2.1"></script>
    <link href="<?php echo $vsdkassets; ?>/static/css/main.css" rel="stylesheet">
</head>
<body>
<noscript>You need to enable JavaScript to run this app.</noscript>
<div id="root"></div>
</body>
</html>
