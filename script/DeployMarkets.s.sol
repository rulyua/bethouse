// SPDX-License-Identifier: MIT
pragma solidity ^0.8.20;

import "forge-std/Script.sol";
import "../src/YesNoMarkets.sol";

contract DeployMarkets is Script {
    function run() external {
        // Hardcoded private key — account 0
        uint256 pk = 0xac0974bec39a17e36ba4a6b4d238ff944bacb478cbed5efcae784d7bf4f2ff80;

        vm.startBroadcast(pk);

        YesNoMarkets markets = new YesNoMarkets();

        console2.log("DEPLOYED_MARKETS:", address(markets));

        vm.stopBroadcast();
    }
}
