<?php

header("Content-Type: application/json; charset=utf-8");

$script = "../script/DeployAll.s.sol:DeployAll"; // IMPORTANT!
$rpcUrl = "http://127.0.0.1:8545";
$privateKey = "0xac0974bec39a17e36ba4a6b4d238ff944bacb478cbed5efcae784d7bf4f2ff80";

$cmd = "forge script $script --rpc-url $rpcUrl --broadcast --private-key $privateKey 2>&1";
$output = shell_exec($cmd);

// Save full log
file_put_contents(__DIR__ . "/deploy_output.log", $output);

if (!$output) {
    echo json_encode([
        "success" => false,
        "error" => "Forge script did not return output"
    ]);
    exit;
}

// ------------------------------------------------------
// UNIVERSAL EXTRACTOR: supports both Forge output styles
// ------------------------------------------------------
function extractAddr($text, $labels) {
    foreach ($labels as $label) {

        // Format A: "LABEL: 0xABC..."
        $regex1 = '/' . preg_quote($label, '/') . '\s*:?\s*(0x[a-fA-F0-9]{40})/';

        // Format B: "LABEL deployed at: 0xABC..."
        $regex2 = '/' . preg_quote($label, '/') . '.*?(0x[a-fA-F0-9]{40})/';

        if (preg_match($regex1, $text, $m)) return $m[1];
        if (preg_match($regex2, $text, $m)) return $m[1];
    }
    return null;
}

// Extract addresses (supports 2 formats for each)
$wrap = extractAddr($output, ["WRAP", "Wrapped Token"]);
$pdt  = extractAddr($output, ["PDT", "Deposit Token"]);
$pool = extractAddr($output, ["POOL", "Pool"]);
$bet  = extractAddr($output, ["BET_HOUSE", "BetHouse"]);

// Validate
if (!$wrap || !$pdt || !$pool || !$bet) {
    echo json_encode([
        "success" => false,
        "error" => "Could not extract all addresses",
        "raw" => $output
    ], JSON_PRETTY_PRINT);
    exit;
}

// ------------------------------------------------------
// Save to contracts.php (using var_export as before)
// ------------------------------------------------------
$contractsFile = __DIR__ . "/bethouse_contracts.php";

$contractsData = [
    "WRAP" => $wrap,
    "PDT" => $pdt,
    "POOL" => $pool,
    "BET_HOUSE" => $bet,
];

file_put_contents($contractsFile, "<?php\nreturn " . var_export($contractsData, true) . ";\n");

echo json_encode([
    "success" => true,
    "message" => "Contracts deployed and saved.",
    "addresses" => $contractsData
], JSON_PRETTY_PRINT);
