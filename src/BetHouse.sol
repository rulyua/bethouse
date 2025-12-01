// SPDX-License-Identifier: MIT
pragma solidity ^0.8.0;

import {ERC20} from "openzeppelin-contracts/contracts/token/ERC20/ERC20.sol";
import {Ownable} from "openzeppelin-contracts/contracts/access/Ownable.sol";
import {ReentrancyGuard} from "openzeppelin-contracts/contracts/security/ReentrancyGuard.sol";

/// ============================================================================
/// POOL TOKEN (must be FIRST so Pool can see it)
/// ============================================================================
contract PoolToken is ERC20, Ownable {
    constructor(string memory name_, string memory symbol_)
        ERC20(name_, symbol_) Ownable() {}

    function mint(address account, uint256 amount) external onlyOwner {
        _mint(account, amount);
    }

    function burn(address account, uint256 amount) external onlyOwner {
        _burn(account, amount);
    }
}

/// ============================================================================
/// POOL  FIXED VERSION
/// ============================================================================
contract Pool is ReentrancyGuard, Ownable {
    address public wrappedToken;
    address public depositToken;

    mapping(address => uint256) private depositedEther;
    mapping(address => uint256) private depositedPDT;
    mapping(address => bool) private depositsLockedMap;

    /// FIX: ETH deposit now PER USER
    mapping(address => bool) private etherDeposited;

    error DepositsAreLocked();
    error InvalidDeposit();
    error AlreadyDeposited();
    error InsufficientAllowance();

    constructor(address wrappedToken_, address depositToken_) {
        wrappedToken = wrappedToken_;
        depositToken = depositToken_;
    }

    /// ========================================================================
    /// DEPOSIT LOGIC
    /// ========================================================================
    function deposit(uint256 value_) external payable {
        if (depositsLockedMap[msg.sender]) revert DepositsAreLocked();

        uint256 toMint = 0;

        // 1) ETH deposit  10 WRAP
        if (msg.value == 0.001 ether) {
            if (etherDeposited[msg.sender]) revert AlreadyDeposited();
            etherDeposited[msg.sender] = true;

            depositedEther[msg.sender] += msg.value;
            toMint += 10;
        }

        // 2) PDT deposit  1 WRAP per PDT
        if (value_ > 0) {
            if (PoolToken(depositToken).allowance(msg.sender, address(this)) < value_) {
                revert InsufficientAllowance();
            }

            depositedPDT[msg.sender] += value_;
            PoolToken(depositToken).transferFrom(msg.sender, address(this), value_);
            toMint += value_;
        }

        if (toMint == 0) revert InvalidDeposit();

        PoolToken(wrappedToken).mint(msg.sender, toMint);
    }

    /// ========================================================================
    /// WITHDRAW EVERYTHING
    /// ========================================================================
    function withdrawAll() external nonReentrant {
        uint256 pdt = depositedPDT[msg.sender];
        uint256 eth = depositedEther[msg.sender];

        depositedPDT[msg.sender] = 0;
        depositedEther[msg.sender] = 0;
        etherDeposited[msg.sender] = false;

        if (pdt > 0) PoolToken(depositToken).transfer(msg.sender, pdt);
        if (eth > 0) payable(msg.sender).call{value: eth}("");

        uint256 bal = balanceOf(msg.sender);
        if (bal > 0) PoolToken(wrappedToken).burn(msg.sender, bal);
    }

    /// ========================================================================
    /// LOCK / UNLOCK
    /// ========================================================================
    function lockDeposits() external {
        depositsLockedMap[msg.sender] = true;
    }

    function adminUnlock(address user) external onlyOwner {
        depositsLockedMap[user] = false;
    }

    function depositsLocked(address user) external view returns (bool) {
        return depositsLockedMap[user];
    }

    /// ========================================================================
    /// VIEW WRAP BALANCE
    /// ========================================================================
    function balanceOf(address user) public view returns (uint256) {
        return PoolToken(wrappedToken).balanceOf(user);
    }
}

/// ============================================================================
/// BET HOUSE
/// ============================================================================
contract BetHouse {
    address public pool;
    uint256 private constant BET_PRICE = 20;
    mapping(address => bool) private bettors;

    error InsufficientFunds();
    error FundsNotLocked();

    constructor(address pool_) {
        pool = pool_;
    }

    function makeBet(address bettor_) external {
        if (Pool(pool).balanceOf(msg.sender) < BET_PRICE) {
            revert InsufficientFunds();
        }
        if (!Pool(pool).depositsLocked(msg.sender)) revert FundsNotLocked();

        bettors[bettor_] = true;
    }

    function isBettor(address bettor_) external view returns (bool) {
        return bettors[bettor_];
    }
}
