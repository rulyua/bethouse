// SPDX-License-Identifier: MIT
pragma solidity ^0.8.20;

contract YesNoMarkets {

    // ──────────────────────────────────────────────
    // MARKET STRUCT
    // ──────────────────────────────────────────────
    struct Market {
        string question;
        string yesLabel;
        string noLabel;

        uint256 yesVotes;
        uint256 noVotes;

        bool closed;
        bool resolvedYes;
    }

    Market[] public markets;

    // Tracks if user voted on a specific market
    mapping(uint256 => mapping(address => bool)) public hasVoted;
    mapping(uint256 => mapping(address => bool)) public votedYes;

    // ──────────────────────────────────────────────
    // EVENTS
    // ──────────────────────────────────────────────
    event MarketCreated(uint256 marketId, string question);
    event VotedYes(uint256 marketId, address user);
    event VotedNo(uint256 marketId, address user);
    event Closed(uint256 marketId);
    event Resolved(uint256 marketId, bool yesWins);

    // ──────────────────────────────────────────────
    // CREATE MARKET
    // ──────────────────────────────────────────────
    function createMarket(
        string memory question,
        string memory yesLabel,
        string memory noLabel
    ) external returns (uint256 id) 
    {
        markets.push(
            Market({
                question: question,
                yesLabel: yesLabel,
                noLabel: noLabel,
                yesVotes: 0,
                noVotes: 0,
                closed: false,
                resolvedYes: false
            })
        );

        id = markets.length - 1;
        emit MarketCreated(id, question);
    }

    // ──────────────────────────────────────────────
    // VIEW HELPERS
    // ──────────────────────────────────────────────
    function marketCount() external view returns (uint256) {
        return markets.length;
    }

    // ──────────────────────────────────────────────
    // VOTING
    // ──────────────────────────────────────────────
    function voteYes(uint256 id) external {
        Market storage m = markets[id];

        require(!m.closed, "Market closed");
        require(!hasVoted[id][msg.sender], "Already voted");

        m.yesVotes += 1;
        hasVoted[id][msg.sender] = true;
        votedYes[id][msg.sender] = true;

        emit VotedYes(id, msg.sender);
    }

    function voteNo(uint256 id) external {
        Market storage m = markets[id];

        require(!m.closed, "Market closed");
        require(!hasVoted[id][msg.sender], "Already voted");

        m.noVotes += 1;
        hasVoted[id][msg.sender] = true;
        votedYes[id][msg.sender] = false;

        emit VotedNo(id, msg.sender);
    }

    // ──────────────────────────────────────────────
    // ADMIN ACTIONS
    // (no owner check — add if needed)
    // ──────────────────────────────────────────────
    function closeMarket(uint256 id) external {
        Market storage m = markets[id];
        require(!m.closed, "Already closed");

        m.closed = true;
        emit Closed(id);
    }

    function resolve(uint256 id, bool yesWins) external {
        Market storage m = markets[id];
        require(m.closed, "Must be closed first");

        m.resolvedYes = yesWins;
        emit Resolved(id, yesWins);
    }
}
