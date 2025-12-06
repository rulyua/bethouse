<?php
function cast($cmd) {

    echo $cmd."<br>";
    // If this is a cast send command → extract only the status line
    if (preg_match('/^\s*cast\s+send\b/i', $cmd)) {

        exec($cmd . " 2>&1", $output);

        foreach ($output as $line) {
            if (stripos($line, 'status') === 0) {
                return $line;
            }
        }
    }
    $res = shell_exec($cmd . " 2>&1");
    echo $res."<br>";
    return $res;
}
