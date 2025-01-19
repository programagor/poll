<?php
/**********************************************
 * Minimal configuration
 **********************************************/
$dbHost = "mariadb";
$dbName = "poll";
$dbUser = "poll";         // or your DB username
$dbPass = "4C73A1EE89C7EF4A034F81DB4D937BD0B6D2B1392E8756463CCDF11F2BF9486A";     // or your DB password

try {
    $pdo = new PDO("mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (Exception $e) {
    die("Database connection failed: " . $e->getMessage());
}

// We'll store current user in a cookie, "user_id".
// If not set, show user selection/creation form.
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    // Clear cookie to allow user to re-choose
    setcookie('user_id', '', time() - 3600);
    header("Location: index.php");
    exit;
}

/**********************************************
 * Handle "pick user" or "create user" if
 * no cookie is set. We'll do it as needed.
 **********************************************/
$currentUserId = null;
$currentUserName = "";

if (!isset($_COOKIE['user_id'])) {
    // Step 1: If user is submitting the form:
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pick_user_action'])) {
        if ($_POST['pick_user_action'] === 'existing' && !empty($_POST['existing_user_id'])) {
            // They picked an existing user
            $selectedId = (int) $_POST['existing_user_id'];
            setcookie('user_id', $selectedId, time() + 86400 * 30);
            header("Location: index.php");
            exit;
        } elseif ($_POST['pick_user_action'] === 'new' && !empty($_POST['new_user_name'])) {
            // They typed a new user name
            $name = trim($_POST['new_user_name']);
            if ($name !== "") {
                // Insert into users table
                $stmt = $pdo->prepare("INSERT INTO users (name) VALUES (:name)");
                $stmt->execute([':name' => $name]);
                $newId = $pdo->lastInsertId();

                setcookie('user_id', $newId, time() + 86400 * 30);
                header("Location: index.php");
                exit;
            }
        }
        // If we get here, something was invalid or empty.
        // We'll just display the form again.
    }

    // Step 2: Show the pick/create user form
    ?>
    <h1>Welcome! Pick your user or create a new one</h1>
    <form method="POST">
        <?php
        // Query existing users
        $usersStmt = $pdo->query("SELECT id, name FROM users ORDER BY name ASC");
        $users = $usersStmt->fetchAll(PDO::FETCH_ASSOC);

        if ($users) {
            echo "<h3>Pick an existing user:</h3>";
            echo "<select name='existing_user_id'>";
            echo "<option value=''>-- Choose a name --</option>";
            foreach ($users as $u) {
                echo "<option value='{$u['id']}'>".htmlspecialchars($u['name'])."</option>";
            }
            echo "</select><br>";
            echo "<button name='pick_user_action' value='existing'>Use Selected User</button>";
            echo "<hr>";
        }
        ?>
        <h3>Or create a new user:</h3>
        <input type="text" name="new_user_name" placeholder="New user name">
        <br>
        <button name="pick_user_action" value="new">Create User</button>
    </form>
    <?php
    exit; // Stop rendering the rest of the page
} else {
    // We have a user_id in the cookie
    $currentUserId = (int)$_COOKIE['user_id'];
    // Get user name from DB
    $stmt = $pdo->prepare("SELECT name FROM users WHERE id = :id");
    $stmt->execute([':id' => $currentUserId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        $currentUserName = $row['name'];
    } else {
        // Cookie references a nonexistent user? Force re-pick.
        setcookie('user_id', '', time() - 3600);
        header("Location: index.php");
        exit;
    }
}

/**********************************************
 * Handle poll creation (optional).
 * If you do NOT want poll creation in the UI,
 * you can remove this block.
 **********************************************/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_poll') {
    $question = trim($_POST['question']);
    $maxVotes = (int)$_POST['max_votes'];
    $isAnonymous = isset($_POST['is_anonymous']) ? 1 : 0;

    if ($question !== "" && $maxVotes >= 1) {
        $stmt = $pdo->prepare("INSERT INTO polls (question, max_votes, is_anonymous) 
                               VALUES (:q, :mv, :ia)");
        $stmt->execute([
            ':q' => $question,
            ':mv' => $maxVotes,
            ':ia' => $isAnonymous
        ]);
    }
    // After creation, reload
    header("Location: index.php");
    exit;
}

/**********************************************
 * Handle poll updates (vote changes, new option)
 **********************************************/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_poll') {
    $pollId     = (int) $_POST['poll_id'];
    $newOption  = isset($_POST['new_option']) ? trim($_POST['new_option']) : "";
    
    // 1) Possibly add a new option (if provided)
    if ($newOption !== "") {
        $stmt = $pdo->prepare("INSERT INTO poll_options (poll_id, option_text, user_id) 
                               VALUES (:pid, :txt, :uid)");
        $stmt->execute([
            ':pid' => $pollId,
            ':txt' => $newOption,
            ':uid' => $currentUserId
        ]);
    }

    // 2) Update votes
    // Get poll info to see max_votes
    $pstmt = $pdo->prepare("SELECT max_votes FROM polls WHERE id = :id");
    $pstmt->execute([':id' => $pollId]);
    $pollRow = $pstmt->fetch(PDO::FETCH_ASSOC);
    if (!$pollRow) {
        // Invalid poll
        header("Location: index.php");
        exit;
    }
    $maxVotes = (int)$pollRow['max_votes'];

    // The user might have selected 0..N options in the form
    // We'll store them in an array
    $selectedOptions = isset($_POST['option_ids']) ? $_POST['option_ids'] : [];
    // Limit to max_votes if necessary
    if ($maxVotes === 1 && count($selectedOptions) > 1) {
        // Single-choice => only keep the first
        $selectedOptions = [reset($selectedOptions)];
    } else if ($maxVotes > 1 && count($selectedOptions) > $maxVotes) {
        // Multi-choice => limit
        $selectedOptions = array_slice($selectedOptions, 0, $maxVotes);
    }

    // Remove old votes from this user for this poll
    $delStmt = $pdo->prepare("DELETE FROM poll_responses WHERE poll_id = :pid AND user_id = :uid");
    $delStmt->execute([
        ':pid' => $pollId,
        ':uid' => $currentUserId
    ]);

    // Insert new votes
    if (!empty($selectedOptions)) {
        $insStmt = $pdo->prepare("INSERT INTO poll_responses (poll_id, option_id, user_id) 
                                  VALUES (:pid, :oid, :uid)");
        foreach ($selectedOptions as $oid) {
            $insStmt->execute([
                ':pid' => $pollId,
                ':oid' => (int)$oid,
                ':uid' => $currentUserId
            ]);
        }
    }

    // done, redirect
    header("Location: index.php");
    exit;
}

/**********************************************
 * Display UI
 **********************************************/

/**********************************************
 * We now have a current user. Show "You are X"
 **********************************************/
echo "<p>You are: <strong>".htmlspecialchars($currentUserName)."</strong> 
      <a href='?action=logout'>(Change user)</a></p>";

// 1) Poll creation form
?>
<h1>Create a New Poll</h1>
<form method="POST">
    <input type="hidden" name="action" value="create_poll">
    <label>Question:
       <input type="text" name="question" required size="50">
    </label><br><br>
    <label>Select at most:
       <input type="number" name="max_votes" value="1" min="1" required>
       items
    </label><br><br>
    <label>
       <input type="checkbox" name="is_anonymous" value="1"> Anonymous Poll?
    </label><br><br>
    <button type="submit">Create Poll</button>
</form>
<hr>

<?php
// 2) List all polls + show vote/results in a single page
$stmtPolls = $pdo->query("SELECT * FROM polls ORDER BY created_at DESC");
$allPolls = $stmtPolls->fetchAll(PDO::FETCH_ASSOC);

foreach ($allPolls as $poll) {
    $pollId = $poll['id'];
    $pollQuestion = $poll['question'];
    $maxVotes = (int)$poll['max_votes'];
    $isAnon = (bool)$poll['is_anonymous'];

    // fetch all options and their vote counts
    // For the counts, we do a LEFT JOIN poll_responses and group
    // then sort by vote_count desc
    $sqlOptions = "
      SELECT 
        poll_options.id, 
        poll_options.option_text,
        poll_options.user_id AS creator_id,
        COALESCE(v.vote_count, 0) AS vote_count
      FROM poll_options
      LEFT JOIN (
          SELECT option_id, COUNT(*) AS vote_count
          FROM poll_responses
          WHERE poll_id = :pid
          GROUP BY option_id
      ) v ON poll_options.id = v.option_id
      WHERE poll_options.poll_id = :pid
      ORDER BY vote_count DESC
    ";
    $stmtOpt = $pdo->prepare($sqlOptions);
    $stmtOpt->execute([':pid' => $pollId]);
    $options = $stmtOpt->fetchAll(PDO::FETCH_ASSOC);

    // find which options the current user has voted for
    $stmtUserVotes = $pdo->prepare("
      SELECT option_id 
      FROM poll_responses
      WHERE poll_id = :pid AND user_id = :uid
    ");
    $stmtUserVotes->execute([
        ':pid' => $pollId,
        ':uid' => $currentUserId
    ]);
    $userVotedOptionIds = $stmtUserVotes->fetchAll(PDO::FETCH_COLUMN);

    // sum total votes for bar chart
    $totalVotes = 0;
    foreach ($options as $opt) {
        $totalVotes += $opt['vote_count'];
    }
    $totalVotes = max($totalVotes, 1); // avoid zero division

    echo "<h2>".htmlspecialchars($pollQuestion)."</h2>";
    echo "<p><em>Select at most {$maxVotes} item".($maxVotes>1?"s":"").".</em></p>";
    if ($isAnon) {
        echo "<p><strong>This poll is anonymous.</strong> (Vote details hidden)</p>";
    } else {
        echo "<p><strong>This poll is not anonymous.</strong> (Shows who voted & who created options)</p>";
    }

    // Show form for updating this poll
    echo "<form method='POST'>";
    echo "<input type='hidden' name='action' value='update_poll'>";
    echo "<input type='hidden' name='poll_id' value='{$pollId}'>";

    foreach ($options as $opt) {
        $optId = $opt['id'];
        $optText = $opt['option_text'];
        $creatorId = $opt['creator_id'];
        $voteCount = $opt['vote_count'];

        // is this option selected by current user?
        $checked = in_array($optId, $userVotedOptionIds) ? "checked" : "";

        // if single-choice poll => radio
        // else => checkbox
        $inputType = ($maxVotes === 1) ? "radio" : "checkbox";
        echo "<div style='margin-bottom:5px;'>";
        echo "<label>";
        echo "<input type='{$inputType}' name='option_ids[]' value='{$optId}' {$checked}> ";
        echo htmlspecialchars($optText);
        echo "</label> ";

        // Show who created the option if not anonymous
        if (!$isAnon && $creatorId) {
            // fetch user name
            $ucstmt = $pdo->prepare("SELECT name FROM users WHERE id = :id");
            $ucstmt->execute([':id' => $creatorId]);
            $creatorRow = $ucstmt->fetch(PDO::FETCH_ASSOC);
            if ($creatorRow) {
                echo "<small>(added by ".htmlspecialchars($creatorRow['name']).")</small>";
            }
        }

        // show vote count + bar
        // compute percentage
        $percent = round(($voteCount / $totalVotes) * 100, 1);
        echo "<br>";
        echo "<span style='color:gray;'>{$voteCount} vote".($voteCount==1?"":"s")." ({$percent}%)</span>";
        echo "<div style='background:#ccc;width:300px;height:10px;margin-top:2px;'>
                <div style='background:#2d6dad;width:{$percent}%;height:10px;'></div>
              </div>";

        // If not anonymous, show who voted for this option
        if (!$isAnon && $voteCount > 0) {
            // fetch the user names who voted for it
            $vstmt = $pdo->prepare("
                SELECT u.name
                FROM poll_responses r
                JOIN users u ON r.user_id = u.id
                WHERE r.poll_id = :pid AND r.option_id = :oid
            ");
            $vstmt->execute([':pid' => $pollId, ':oid' => $optId]);
            $voters = $vstmt->fetchAll(PDO::FETCH_COLUMN);
            $voterList = implode(", ", array_map('htmlspecialchars', $voters));
            echo "<small>Voted by: {$voterList}</small>";
        }

        echo "</div>";
    }

    // Provide a text field for adding a new option
    echo "<div style='margin-top:10px;'>";
    echo "<input type='text' name='new_option' placeholder='Add a new option...' style='width:300px;'>";
    echo "<button type='submit' style='margin-left:5px;'>Add Option</button>";
    echo "</div>";

    // Provide a separate button for updating your votes
    echo "<div style='margin-top:10px;'>";
    echo "<button type='submit'>Update My Vote</button>";
    echo "</div>";
    echo "</form>";

    echo "<hr>";
}
?>
