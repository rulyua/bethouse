<?php

$RPC = "http://127.0.0.1:8545";
$pk  = "0xac0974bec39a17e36ba4a6b4d238ff944bacb478cbed5efcae784d7bf4f2ff80";

$cmd = "forge script script/DeployMarkets.s.sol:DeployMarkets "
     . "--rpc-url $RPC --broadcast --json "
     . "--private-key $pk 2>&1";

$out = shell_exec($cmd);

echo "<pre>$out</pre>";

if (preg_match('/DEPLOYED_MARKETS.*?(0x[a-fA-F0-9]{40})/', $out, $m)) {
    $addr = $m[1];

    file_put_contents(__DIR__ . "/bethouse_contracts.php", "<?php\nreturn [\n    'MARKETS' => '$addr'\n];\n");

    echo "<h2>✓ Saved to bethouse_contracts.php</h2>";
    echo "Address: <b>$addr</b>";
} else {
    echo "<h2 style='color:red'>Deploy failed — address not found</h2>";
}
