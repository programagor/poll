<?php
/**********************************************
 * Configuration
 **********************************************/
$dbHost = "mariadb";
$dbName = "poll";
$dbUser = "poll";       // change as necessary
$dbPass = "4C73A1EE89C7EF4A034F81DB4D937BD0B6D2B1392E8756463CCDF11F2BF9486A";   // change as necessary

try {
    $pdo = new PDO("mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (Exception $e) {
    die("Database connection error: " . $e->getMessage());
}

/**********************************************
 * A tiny "router" using ?action=
 **********************************************/
$action = isset($_GET['action']) ? $_GET['action'] : 'list';

switch ($action) {
    case 'list':
        list_polls($pdo);
        break;
    case 'create':
        create_poll($pdo);
        break;
    case 'view':
        view_poll($pdo);
        break;
    case 'vote':
        cast_vote($pdo);
        break;
    default:
        list_polls($pdo);
        break;
}

/**********************************************
 * Display list of polls
 **********************************************/
function list_polls($pdo)
{
    $stmt = $pdo->query("SELECT * FROM polls ORDER BY created_at DESC");
    $polls = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo "<h1>All Polls</h1>";
    echo "<a href='?action=create'>Create New Poll</a>";
    echo "<ul>";
    foreach ($polls as $poll) {
        echo "<li><a href='?action=view&id={$poll['id']}'>{$poll['question']}</a></li>";
    }
    echo "</ul>";
}

/**********************************************
 * Create a new poll (form + insert)
 **********************************************/
function create_poll($pdo)
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $question = trim($_POST['question']);
        $maxVotes = (int)($_POST['max_votes']);

        if (!$question) {
            echo "Poll question cannot be empty.<br>";
        } else {
            $stmt = $pdo->prepare("INSERT INTO polls (question, max_votes) VALUES (:question, :mv)");
            $stmt->execute([
                ':question' => $question,
                ':mv'       => $maxVotes
            ]);
            $pollId = $pdo->lastInsertId();
            header("Location: ?action=view&id=$pollId");
            exit;
        }
    }

    // Show creation form
    echo "<h1>Create a New Poll</h1>";
    echo "<form method='POST'>";
    echo "Poll Question: <br><input type='text' name='question' size='50'><br><br>";
    echo "Max Votes (1 for single-choice, or a higher number for multiple-choice):<br>";
    echo "<input type='number' name='max_votes' value='1' min='1'><br><br>";
    echo "<input type='submit' value='Create Poll'>";
    echo "</form>";
    echo "<p><a href='?action=list'>Back to list</a></p>";
}

/**********************************************
 * View a poll, show options, results, and
 * allow the user to add an option or vote.
 **********************************************/
function view_poll($pdo)
{
    if (!isset($_GET['id'])) {
        echo "No poll specified.";
        return;
    }
    $pollId = (int)$_GET['id'];

    // Fetch poll
    $stmt = $pdo->prepare("SELECT * FROM polls WHERE id = :id");
    $stmt->execute([':id' => $pollId]);
    $poll = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$poll) {
        echo "Poll not found.";
        return;
    }

    // If user has added a new option
    if (isset($_POST['new_option']) && isset($_POST['user_name'])) {
        $newOption = trim($_POST['new_option']);
        $createdBy = trim($_POST['user_name']);
        if ($newOption) {
            $optStmt = $pdo->prepare("INSERT INTO poll_options (poll_id, option_text, created_by) VALUES (:pid, :txt, :cb)");
            $optStmt->execute([
                ':pid' => $pollId,
                ':txt' => $newOption,
                ':cb'  => $createdBy
            ]);
        }
    }

    // Fetch options
    $stmt = $pdo->prepare("SELECT * FROM poll_options WHERE poll_id = :id");
    $stmt->execute([':id' => $pollId]);
    $options = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Calculate total votes for each option
    $counts = [];
    foreach ($options as $opt) {
        $counts[$opt['id']] = 0;
    }
    $stmt = $pdo->prepare("SELECT option_id, COUNT(*) as cnt FROM poll_responses WHERE poll_id = :id GROUP BY option_id");
    $stmt->execute([':id' => $pollId]);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $counts[$row['option_id']] = $row['cnt'];
    }

    // Show poll info
    echo "<h1>{$poll['question']}</h1>";
    echo "<p>Max votes: {$poll['max_votes']}</p>";

    // Show form for voting
    echo "<form method='POST' action='?action=vote&id={$poll['id']}'>";
    echo "<input type='text' name='user_name' placeholder='Your Name' required>";
    echo "<input type='hidden' name='poll_id' value='{$poll['id']}'>";
    
    // Display options
    foreach ($options as $opt) {
        echo "<div>";
        if ($poll['max_votes'] == 1) {
            // Single-choice
            echo "<input type='radio' name='option_ids[]' value='{$opt['id']}'> ";
        } else {
            // Multiple-choice
            echo "<input type='checkbox' name='option_ids[]' value='{$opt['id']}'> ";
        }
        echo htmlspecialchars($opt['option_text']) . " ({$counts[$opt['id']]} votes)";
        echo "</div>";
    }

    echo "<br><input type='submit' value='Submit Vote'>";
    echo "</form>";

    // Form to add a new option
    echo "<h3>Add a new option</h3>";
    echo "<form method='POST' action='?action=view&id={$poll['id']}'>";
    echo "<input type='text' name='new_option' placeholder='New option text' required>";
    echo "<input type='text' name='user_name' placeholder='Your Name' required>";
    echo "<button type='submit'>Add Option</button>";
    echo "</form>";

    // Show results visually
    echo "<h2>Results</h2>";
    // Compute total votes
    $totalVotes = array_sum($counts);
    if ($totalVotes == 0) $totalVotes = 1; // avoid division by zero

    echo "<div style='width:400px;'>";
    foreach ($options as $opt) {
        $pct = round(($counts[$opt['id']] / $totalVotes) * 100, 1);
        echo "<div style='margin:5px 0;'>{$opt['option_text']} - {$counts[$opt['id']]} votes";
        echo "<div style='background:#ccc;width:100%;'><div style='background:#2d6dad;height:20px;width:{$pct}%;'></div></div>";
        echo "<small>{$pct}%</small></div>";
    }
    echo "</div>";

    echo "<p><a href='?action=list'>Back to list</a></p>";
}

/**********************************************
 * Cast a vote (or edit vote) for a poll
 **********************************************/
function cast_vote($pdo)
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $pollId    = (int)$_POST['poll_id'];
        $userName  = trim($_POST['user_name']);
        $optionIds = isset($_POST['option_ids']) ? $_POST['option_ids'] : [];

        // Load poll to determine max_votes
        $stmt = $pdo->prepare("SELECT * FROM polls WHERE id = :id");
        $stmt->execute([':id' => $pollId]);
        $poll = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$poll) {
            echo "Invalid poll.";
            return;
        }

        // If single choice poll, ensure only one option
        if ($poll['max_votes'] == 1 && count($optionIds) > 1) {
            // keep only the first selected to simplify
            $optionIds = [reset($optionIds)];
        }

        // If multiple-choice, limit to max_votes
        if ($poll['max_votes'] > 1 && count($optionIds) > $poll['max_votes']) {
            $optionIds = array_slice($optionIds, 0, $poll['max_votes']);
        }

        // Remove old votes from this user (so they can "edit" their choice)
        $delStmt = $pdo->prepare("DELETE FROM poll_responses WHERE poll_id = :pid AND user_name = :uname");
        $delStmt->execute([
            ':pid'   => $pollId,
            ':uname' => $userName
        ]);

        // Insert new votes
        $insStmt = $pdo->prepare("INSERT INTO poll_responses (poll_id, option_id, user_name) VALUES (:pid, :oid, :uname)");
        foreach ($optionIds as $oid) {
            $insStmt->execute([
                ':pid'   => $pollId,
                ':oid'   => $oid,
                ':uname' => $userName
            ]);
        }

        header("Location: ?action=view&id=$pollId");
        exit;
    }
    
    echo "Invalid request.";
}
?>
