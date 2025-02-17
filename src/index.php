<?php
/****************************************************
 *  0) INITIAL SETUP: DB & HEADERS
 ****************************************************/

/* variable that holds the title of the page based on the domain */
$pageTitle = "";

 // If domain is nonfiction-poll.mckay-bednar.net, use db poll_nonfiction.
 // If it is poll.mckay-bednar.net, use db poll.
if ($_SERVER['HTTP_HOST'] == "nonfiction-poll.mckay-bednar.net") {
    $pageTitle = "Non-fiction Book Club - nipaluna, lutruwita - Polls";
    $dbHost = "mariadb";
    $dbName = "poll_nonfiction";
    $dbUser = "poll";
    $dbPass = "4C73A1EE89C7EF4A034F81DB4D937BD0B6D2B1392E8756463CCDF11F2BF9486A";
    define('PEPPER', "2F6DA63F54E271DD399242FEC488302AC2E20D8F9CE3FF5BD2309D529C647EAD");
    $pageTitle = "Non-fiction Book Club - nipaluna, lutruwita - Polls";
} elseif ($_SERVER['HTTP_HOST'] == "poll.mckay-bednar.net") {
    $dbHost = "mariadb";
    $dbName = "poll";
    $dbUser = "poll";
    $dbPass = "4C73A1EE89C7EF4A034F81DB4D937BD0B6D2B1392E8756463CCDF11F2BF9486A";
    define('PEPPER', "2F6DA63F54E271DD399242FEC488302AC2E20D8F9CE3FF5BD2309D529C647EAD");
} elseif ($_SERVER['HTTP_HOST'] == "poll-dev.mckay-bednar.net") {
    $pageTitle = "Polls - Dev";
    $dbHost = "mariadb";
    $dbName = "poll_dev";
    $dbUser = "poll";
    $dbPass = "4C73A1EE89C7EF4A034F81DB4D937BD0B6D2B1392E8756463CCDF11F2BF9486A";
    define('PEPPER', "2F6DA63F54E271DD399242FEC488302AC2E20D8F9CE3FF5BD2309D529C647EAD");
} else {
    die("Unknown domain.");
}

try {
    $pdo = new PDO("mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(Exception $e) {
    die("DB connection error: " . $e->getMessage());
}



/**
 * Create a random hex salt of $numBytes length.
 */
function generateRandomSalt($numBytes = 32): string
{
    return bin2hex(random_bytes($numBytes));
}

/**
 * Hash a password with salt + pepper + Argon2.
 */
function createPasswordHash(string $plainPassword, string $salt): string
{
    // 1) Combine password + pepper + salt
    $peppered = $plainPassword . PEPPER . $salt;

    // 2) Pre-hash with SHA3-512 (for arbitrarily long inputs).
    //    We specify "true" for binary output, so Argon2 sees raw bytes.
    $preHash = hash('sha3-512', $peppered, true);

    // 3) Argon2 hash the result
    return password_hash($preHash, PASSWORD_ARGON2ID);
}

/**
 * Verify a given password against the stored Argon2 digest.
 */
function verifyPassword(string $plainPassword, string $dbHash, string $salt): bool
{
    $peppered = $plainPassword . PEPPER . $salt;
    $preHash  = hash('sha3-512', $peppered, true);

    return password_verify($preHash, $dbHash);
}


session_set_cookie_params([
    'lifetime' => 60 * 60 * 24 * 365 * 5, // 5 years
    'path'     => '/',
    'domain'   => $_SERVER['HTTP_HOST'],
    'secure'   => true,
    'httponly' => true,
    'samesite' => 'Strict'
]);
ini_set('session.gc_maxlifetime', 60 * 60 * 24 * 365 * 5); // 5 years
session_start(); // We'll store 'current_user_id' in the session

$currentUserId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;



/****************************************************
 *  1) LOGIN/LOGOUT/AUTH LOGIC
 ****************************************************/

// If user clicked "logout" link, clear the session
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    session_destroy();
    header("Location: /");
    exit;
}



// If user is attempting to log in with a password
if (isset($_POST['action']) && $_POST['action'] === 'login_with_password') {
    $uId   = (int)($_POST['login_user_id'] ?? 0);
    $plain = trim($_POST['the_password'] ?? "");
    $return_to = $_POST['return_to'] ?? "/";

    // Fetch the user row again
    $stmt = $pdo->prepare("SELECT id, password_hash, salt FROM users WHERE id=:id");
    $stmt->execute([':id' => $uId]);
    $userRow = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$userRow) {
        echo "<p style='color:red;'>User does not exist.</p>";
        exit;
    }

    // If password_hash is null, no password needed, auto login
    // But that scenario won't happen here, because we only come in if we saw a password_hash earlier
    if ($userRow['password_hash'] === null) {
        $_SESSION['user_id'] = $uId;
        header("Location: ".$return_to);
        exit;
    }

    // Check password
    $dbHash = $userRow['password_hash'];
    $salt   = $userRow['salt'];
    if (verifyPassword($plain, $dbHash, $salt)) {
        // success
        $_SESSION['user_id'] = $uId;
        header("Location: ".$return_to);
        exit;
    } else {
        $_SESSION['flash_error'] = "Incorrect password.";
        header("Location: ?login_user_id={$uId}&return_to=".urlencode($return_to));
        exit;
    }
}

// If user wants to log in as an existing user
if (isset($_GET['login_user_id'])) {
    $uId = (int)$_GET['login_user_id'];

    // Fetch user info
    $stmt = $pdo->prepare("SELECT id, password_hash, salt FROM users WHERE id=:id");
    $stmt->execute([':id' => $uId]);
    $userRow = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$userRow) {
        // no such user
        header("Location: /");
        exit;
    }

    // If there's NO password_hash => immediate login
    if ($userRow['password_hash'] === null) {
        $_SESSION['user_id'] = $uId;
        if (isset($_GET['return_to'])) {
            header("Location: ".$_GET['return_to']);
            exit;
        }
        header("Location: /");
        exit;
    }

    // Otherwise, prompt for password
    // We'll display a simple form:
    $return_to = isset($_GET['return_to']) ? htmlspecialchars($_GET['return_to']) : "/";
    ?>
    <!DOCTYPE html>
    <html>
    <head>
      <meta charset="UTF-8">
      <title>Log In as <?php
        $stmt = $pdo->prepare("SELECT name FROM users WHERE id=:id");
        $stmt->execute([':id' => $uId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        echo htmlspecialchars($row['name'])." | ".$pageTitle;
      ?></title>
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <link rel="stylesheet" href="styles.css">
    </head>
    <body>
      <div class="container">
        <h1>Enter Password</h1>
        <p>Log in as: <strong><?php echo htmlspecialchars($row['name']); ?></strong></p>
        <form method="POST">
          <input type="hidden" name="action" value="login_with_password">
          <input type="hidden" name="login_user_id" value="<?php echo $uId; ?>">
          <input type="hidden" name="return_to" value="<?php echo $return_to ?>">
          <?php if (isset($_SESSION['flash_error']) && $_SESSION['flash_error'] === "Incorrect password.") { ?>
            <p style="color:red;">Incorrect password.</p>
          <?php unset($_SESSION['flash_error']); } ?>
          <input type="password" name="the_password" placeholder="Password" class="text-field">
          <button type="submit" class="button">Log In</button>
        </form>
        <p><a href="<?php echo $return_to; ?>">Cancel</a></p>
      </div>
    </body>
    </html>
    <?php
    exit; // Stop normal flow
}

// If user wants to create a new user
if (isset($_POST['action']) && $_POST['action'] === 'create_user') {
    $newName = trim($_POST['new_user_name'] ?? "");
    $newPass = trim($_POST['new_user_password'] ?? "");
    $return_to = isset($_POST['return_to']) ? $_POST['return_to'] : "/";

    if ($newName === "") {
        // no username provided
        $_SESSION['flash_error'] = "Username cannot be blank.";
        header("Location: ".$return_to);
        exit;
    }

    // Check if user already exists
    $checkStmt = $pdo->prepare("SELECT id FROM users WHERE LOWER(name) = LOWER(:uname)");
    $checkStmt->execute([':uname' => $newName]);
    if ($checkStmt->fetch()) {
        // Log in as existing user that user has no password
        $loginStmt = $pdo->prepare("SELECT id FROM users WHERE name = :uname AND password_hash IS NULL");
        $loginStmt->execute([':uname' => $newName]);
        $loginRow = $loginStmt->fetch(PDO::FETCH_ASSOC);
        if ($loginRow) {
            $_SESSION['user_id'] = $loginRow['id'];
            header("Location: ".$return_to);
            exit;
        }
        // look for one with password
        
        $loginStmt = $pdo->prepare("SELECT id FROM users WHERE LOWER(name) = LOWER(:uname) AND password_hash IS NOT NULL");
        $loginStmt->execute([':uname' => $newName]);
        $loginRow = $loginStmt->fetch(PDO::FETCH_ASSOC);
        if ($loginRow) {
            // if password was provided, compare with db:
            if (isset($_POST['new_user_password']) && $_POST['new_user_password'] !== "") {
                
                // Check password
                $dbHash = $userRow['password_hash'];
                $salt   = $userRow['salt'];
                if (verifyPassword($plain, $dbHash, $salt)) {
                    // success
                    $_SESSION['user_id'] = $uId;
                    header("Location: ".$return_to);
                    exit;
                }
                $_SESSION['flash_error'] = "Incorrect password.";
                header("Location: ?login_user_id={$uId}&return_to=".urlencode($return_to));
                exit;
                
            }
            header("Location: ?login_user_id=".$loginRow['id']."&return_to=".urlencode($return_to));
            exit;
        }

        


        exit;
    }

    // If password is blank => password_hash=null, salt=null
    $passwordHash = null;
    $salt = null;

    if ($newPass !== "") {
        $salt = generateRandomSalt(32);
        $passwordHash = createPasswordHash($newPass, $salt);
    }

    // Insert user
    $stmt = $pdo->prepare("
        INSERT INTO users (name, password_hash, salt) 
        VALUES (:name, :pwh, :salt)
    ");
    $stmt->execute([
        ':name' => $newName,
        ':pwh'  => $passwordHash,
        ':salt' => $salt
    ]);

    // Get new ID
    $newId = $pdo->lastInsertId();
    // Log them in
    $_SESSION['user_id'] = $newId;

    header("Location: ".$return_to);
    exit;
}



/****************************************************
 *  2) IF NOT LOGGED IN, SHOW LOGIN PAGE (and stop)
 ****************************************************/
if (!$currentUserId) {
    $return_to = urlencode($_SERVER['REQUEST_URI']);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
      <meta charset="UTF-8">
      <title>Log In | <?php echo $pageTitle; ?></title>
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <link rel="stylesheet" href="styles.css">
      <link rel="icon" href="favicon.png">
    </head>
    <body>
      <div class="container">
      <h1>Non-fiction Book Club - nipaluna, lutruwita - Polls</h1>
        <h2>Select User</h2>
        <p>Choose an existing user:</p>
        <ul>
        <?php
            $userRows = $pdo->query("SELECT id, name FROM users ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
            foreach($userRows as $u) {
                $uid = $u['id'];
                $uname = htmlspecialchars($u['name']);
                echo "<li><a href='?login_user_id={$uid}&return_to={$return_to}'>{$uname}</a></li>";
            }
        ?>
        </ul>
        <hr>
        <h2>Please enter your name</h2>
        <form method="POST">
            <input type="hidden" name="action" value="create_user">
            <input type="hidden" name="return_to" value="<?php echo htmlspecialchars($_SERVER['REQUEST_URI']); ?>">
            <?php if (isset($_SESSION['flash_error']) && $_SESSION['flash_error'] === "That username is already taken.") { ?>
                <p style="color:red;">That username is already taken.</p>
            <?php unset($_SESSION['flash_error']); } ?>
            <input type="text" name="new_user_name" placeholder="Your name" class="text-field">
            <!--<input type="password" name="new_user_password" placeholder="Optional password" class="text-field">-->
            <button type="submit" class="button">Continue</button>
        </form>
      </div>
    </body>
    </html>
    <?php
    exit; // Done with the login screen
}


/****************************************************
 *  3) AUTHENTICATED: HANDLE POLL/OPTION CRUD & VOTING
 ****************************************************/

// 3a) Create a new poll
if (isset($_POST['action']) && $_POST['action'] === 'create_poll') {
    $question = trim($_POST['question'] ?? "");
    $maxVotes = (int)($_POST['max_votes'] ?? 1);
    $isAnon   = isset($_POST['is_anonymous']) ? 1 : 0;
    // multiline initial options
    $rawOptions = trim($_POST['initial_options'] ?? "");

    if ($question !== "" && $maxVotes >= 1) {

        $closingAt = null;
        if (isset($_POST['has_closing']) && $_POST['has_closing'] === '1' && !empty($_POST['closing_at'])) {
            // Convert the datetime-local value to a MySQL DATETIME string
            $closingAt = date('Y-m-d H:i:s', strtotime($_POST['closing_at']));
        }

        $stmt = $pdo->prepare("
            INSERT INTO polls (question, max_votes, is_anonymous, user_id, closing_at) 
            VALUES (:q, :mv, :anon, :uid, :closing_at)
        ");
        $stmt->execute([
            ':q'           => $question,
            ':mv'          => $maxVotes,
            ':anon'        => $isAnon,
            ':uid'         => $currentUserId,
            ':closing_at'  => $closingAt
        ]);
        $pollId = $pdo->lastInsertId();

        // Insert initial options (one per line)
        if ($rawOptions !== "") {
            $lines = explode("\n", $rawOptions);
            foreach ($lines as $line) {
                $optText = trim($line);
                if ($optText !== "") {
                    $optStmt = $pdo->prepare("INSERT INTO poll_options (poll_id, option_text, user_id) 
                                              VALUES (:pid, :otext, :ouid)");
                    $optStmt->execute([
                        ':pid'  => $pollId,
                        ':otext'=> $optText,
                        ':ouid' => $currentUserId
                    ]);
                }
            }
        }
    }
    // Go back to home
    header("Location: /");
    exit;
}

// 3b) Delete a poll
if (isset($_GET['action']) && $_GET['action'] === 'delete_poll') {
    $pollId = (int)($_GET['id'] ?? 0);

    // Check if poll exists and if user can delete it
    $pstmt = $pdo->prepare("SELECT user_id FROM polls WHERE id=:id");
    $pstmt->execute([':id'=>$pollId]);
    $pollRow = $pstmt->fetch(PDO::FETCH_ASSOC);
    if ($pollRow) {
        $pollCreatorId = $pollRow['user_id'];
        // If poll has no valid creator or the user is the poll's creator => can delete
        if (empty($pollCreatorId) || $pollCreatorId == $currentUserId) {
            $delStmt = $pdo->prepare("DELETE FROM polls WHERE id=:id");
            $delStmt->execute([':id'=>$pollId]);
        }
    }
    header("Location: /");
    exit;
}

// 3c) Add a new option to a poll
if (isset($_POST['action']) && $_POST['action'] === 'add_option') {
    $pollId = (int)($_POST['poll_id'] ?? 0);
    $newOpt = trim($_POST['new_option_text'] ?? "");

    if ($newOpt !== "") {
        $stmt = $pdo->prepare("INSERT INTO poll_options (poll_id, option_text, user_id) 
                               VALUES (:pid, :txt, :uid)");
        $stmt->execute([
            ':pid' => $pollId,
            ':txt' => $newOpt,
            ':uid' => $currentUserId
        ]);
    }
    // Return to poll page
    header("Location: ?action=view_poll&id={$pollId}");
    exit;
}

// 3d) Delete an option
if (isset($_GET['action']) && $_GET['action'] === 'delete_option') {
    $optId = (int)($_GET['opt_id'] ?? 0);
    $pollId = (int)($_GET['poll_id'] ?? 0);

    // We can only delete if:
    //   (poll creator == current user) OR (option creator == current user) OR (option creator is null)
    // AND
    //   (option has no votes OR only the current user voted for it)
    $sql = "
      SELECT 
        polls.user_id AS poll_creator,
        poll_options.user_id AS option_creator,
        (SELECT COUNT(*) 
         FROM poll_responses 
         WHERE option_id = poll_options.id) AS total_votes,
        (SELECT COUNT(*) 
         FROM poll_responses 
         WHERE option_id = poll_options.id
           AND user_id <> :curUser) AS other_votes
      FROM poll_options
      JOIN polls ON poll_options.poll_id = polls.id
      WHERE poll_options.id = :optId
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':optId'   => $optId,
        ':curUser' => $currentUserId
    ]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        $pollCreator   = $row['poll_creator'];
        $optionCreator = $row['option_creator'];
        $otherVotes    = $row['other_votes'];

        $creatorCheck = (
            $pollCreator == $currentUserId || 
            $optionCreator == $currentUserId || 
            empty($optionCreator)
        );
        $voteCheck = ($otherVotes == 0);

        if ($creatorCheck && $voteCheck) {
            $delStmt = $pdo->prepare("DELETE FROM poll_options WHERE id=:optId");
            $delStmt->execute([':optId'=>$optId]);
        }
    }

    header("Location: ?action=view_poll&id={$pollId}");
    exit;
}

// 3e) Cast or update vote (checkbox "onchange")
if (isset($_POST['action']) && $_POST['action'] === 'vote') {
    $pollId    = (int)($_POST['poll_id'] ?? 0);
    $optId     = (int)($_POST['option_id'] ?? 0);
    $isChecked = (int)($_POST['is_checked'] ?? 0); 

    // Find poll info for max_votes
    $pstmt = $pdo->prepare("SELECT max_votes, closing_at FROM polls WHERE id=:id");
    $pstmt->execute([':id'=>$pollId]);
    $pollRow = $pstmt->fetch(PDO::FETCH_ASSOC);
    if (!$pollRow) {
        header("Location: /");
        exit;
    }
    $maxVotes = (int)$pollRow['max_votes'];
    if (!empty($pollRow['closing_at'])) {
        $closing = new DateTime($pollRow['closing_at']);
        $now = new DateTime();
        if ($now > $closing) {
            // Poll is closed—reject vote changes.
            header("Location: ?action=view_poll&id=$pollId");
            exit;
        }
    }

    // <-- NEW: Different logic if maxVotes == 1 (radio) vs. >1 (checkbox)
    if ($maxVotes === 1) {
        // Remove any existing vote for this user in this poll:
        $removeOld = $pdo->prepare("DELETE FROM poll_responses WHERE poll_id=:pid AND user_id=:uid");
        $removeOld->execute([
            ':pid' => $pollId,
            ':uid' => $currentUserId
        ]);
        // If user clicked a radio (is_checked=1), insert the new vote
        if ($isChecked) {
            $ins = $pdo->prepare("INSERT INTO poll_responses (poll_id, option_id, user_id) 
                                  VALUES (:pid, :oid, :uid)");
            $ins->execute([
                ':pid'=>$pollId,
                ':oid'=>$optId,
                ':uid'=>$currentUserId
            ]);
        }
    } else {
        // Original multiple-choice logic
        // user wants to add a vote
        if ($isChecked) {
            $countStmt = $pdo->prepare("SELECT COUNT(*) FROM poll_responses WHERE poll_id=:pid AND user_id=:uid");
            $countStmt->execute([
                ':pid'=>$pollId,
                ':uid'=>$currentUserId
            ]);
            $voteCount = $countStmt->fetchColumn();
            if ($voteCount < $maxVotes) {
                // Insert if not already voting for that option
                $dupeCheck = $pdo->prepare("SELECT id FROM poll_responses 
                                            WHERE poll_id=:pid AND option_id=:oid AND user_id=:uid");
                $dupeCheck->execute([
                    ':pid'=>$pollId, 
                    ':oid'=>$optId, 
                    ':uid'=>$currentUserId
                ]);
                if (!$dupeCheck->fetch()) {
                    $ins = $pdo->prepare("INSERT INTO poll_responses (poll_id, option_id, user_id) 
                                          VALUES (:pid, :oid, :uid)");
                    $ins->execute([
                        ':pid'=>$pollId,
                        ':oid'=>$optId,
                        ':uid'=>$currentUserId
                    ]);
                }
            }
        } else {
            // user wants to remove a vote
            $del = $pdo->prepare("DELETE FROM poll_responses 
                                  WHERE poll_id=:pid 
                                    AND option_id=:oid 
                                    AND user_id=:uid");
            $del->execute([
                ':pid'=>$pollId,
                ':oid'=>$optId,
                ':uid'=>$currentUserId
            ]);
        }
    }

    header("Location: ?action=view_poll&id=$pollId");
    exit;
}

// Action to remove vote for single-choice polls
if (isset($_POST['action']) && $_POST['action'] === 'remove_vote') {
    $pollId = (int)($_POST['poll_id'] ?? 0);
    // Has the poll closed?
    $pstmt = $pdo->prepare("SELECT max_votes, closing_at FROM polls WHERE id=:id");
    $pstmt->execute([':id'=>$pollId]);
    $pollRow = $pstmt->fetch(PDO::FETCH_ASSOC);
    if (!empty($pollRow['closing_at'])) {
        $closing = new DateTime($pollRow['closing_at']);
        $now = new DateTime();
        if ($now > $closing) {
            // Poll is closed—reject vote changes.
            header("Location: ?action=view_poll&id=$pollId");
            exit;
        }
    }
    // Remove all votes for this user for the poll
    $del = $pdo->prepare("DELETE FROM poll_responses WHERE poll_id=:pid AND user_id=:uid");
    $del->execute([
        ':pid' => $pollId,
        ':uid' => $currentUserId
    ]);
    header("Location: ?action=view_poll&id={$pollId}");
    exit;
}


/****************************************************
 *  4) PAGE DISPLAY (NO MORE REDIRECTS)
 ****************************************************/
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title><?php
    if (isset($_GET['action']) && $_GET['action'] === 'view_poll') {
        $pollId = (int)($_GET['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT question FROM polls WHERE id=:id");
        $stmt->execute([':id'=>$pollId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            echo htmlspecialchars($row['question'])." | ".$pageTitle;
        }
    }
    echo $pageTitle;
  ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <!-- Link our external stylesheet -->
  <link rel="stylesheet" href="styles.css">
  <link rel="icon" href="favicon.png">
  <script>
  // Simple toggler for "Create Poll" collapsible
  function toggleCreatePoll() {
    const btn = document.getElementById('toggle-create-btn');
    const content = document.getElementById('createPollContent');
    if (content.style.display === 'none') {
        content.style.display='block';
        btn.classList.remove('collapsed');
    } else {
        content.style.display='none';
        btn.classList.add('collapsed');
    }
  }

  // For limiting max number of checkboxes per poll
  function setupMaxVotes(pollId, maxVotes) {
    let checkboxes;
      if (maxVotes > 1 || maxVotes == 0) {
        checkboxes = document.querySelectorAll('.poll'+pollId+' input[type=checkbox].vote-check');
      }  else {
        checkboxes = document.querySelectorAll('.poll'+pollId+' input[type=radio].vote-radio');
      }
        function updateDisabled() {
            if (maxVotes === 1) {
                // For radio buttons, we don't need to disable anything
                return;
            }
            if (maxVotes === 0) {
                // For no votes allowed, disable all
                for (let cb of checkboxes) {
                    cb.disabled = true;
                }
                return;
            }
            // Count checked boxes
            let checkedCount = 0;
            for (let cb of checkboxes) {
                if (cb.checked) {
                    checkedCount++;
                }
            }
            // If we have maxVotes checked, disable the rest
            if (checkedCount >= maxVotes) {
                for (let cb of checkboxes) {
                    if (!cb.checked) {
                        cb.disabled = true;
                    }
                }
            } else {
                for (let cb of checkboxes) {
                    cb.disabled = false;
                }
            }
        }
        // Attach event handlers
        for (let cb of checkboxes) {
            cb.addEventListener('change', function(){
                updateDisabled();
                // Immediately submit the vote
                let isChecked = cb.checked ? 1 : 0;
                let pollIdVal = cb.dataset.pollid;
                let optIdVal  = cb.dataset.optid;
                let form = document.createElement('form');
                form.method = 'POST';
                form.style.display = 'none';

                let a1 = document.createElement('input');
                a1.type='hidden'; a1.name='action'; a1.value='vote';
                form.appendChild(a1);

                let a2 = document.createElement('input');
                a2.type='hidden'; a2.name='poll_id'; a2.value=pollIdVal;
                form.appendChild(a2);

                let a3 = document.createElement('input');
                a3.type='hidden'; a3.name='option_id'; a3.value=optIdVal;
                form.appendChild(a3);

                let a4 = document.createElement('input');
                a4.type='hidden'; a4.name='is_checked'; a4.value=isChecked;
                form.appendChild(a4);

                document.body.appendChild(form);
                form.submit();
            });
        }
        // Initial pass
        updateDisabled();
    }
  
  </script>
</head>
<body>
<div class="container">

<?php
// "You are: X" & logout
$uStmt = $pdo->prepare("SELECT name FROM users WHERE id=:id");
$uStmt->execute([':id' => $currentUserId]);
$uRow = $uStmt->fetch(PDO::FETCH_ASSOC);
$currentUserName = $uRow ? $uRow['name'] : "Unknown";

echo "<div class='user-info'>You are: <strong>".htmlspecialchars($currentUserName)."</strong> 
      <a href='?action=logout' class='logout-link'>(Change user)</a></div>";


// Router: if ?action=view_poll&id=..., show single poll detail
if (isset($_GET['action']) && $_GET['action'] === 'view_poll') {
    $pollId = (int)($_GET['id'] ?? 0);
    echo "<h1>Non-fiction Book Club - nipaluna, lutruwita</h1>";
    showPollDetail($pdo, $pollId, $currentUserId);
} else {
    // Otherwise, show the home page
    showHomePage($pdo, $currentUserId);
}

echo "</div>"; // end .container

/****************************************************
 *  Functions for UI Rendering
 ****************************************************/

function showHomePage($pdo, $currentUserId) {
    ?>
    <h1>Non-fiction Book Club - nipaluna, lutruwita</h1>
    <button class="toggle-button collapsed" id="toggle-create-btn" onclick="toggleCreatePoll()">
      <span class="toggle-arrow">▶</span> Create a Poll
    </button>
    <div id="createPollContent" class="collapsible-content poll-container" style="display:none;">
        <form method="POST">
            <input type="hidden" name="action" value="create_poll">
            <p>
              <label>Question:<br>
                <input type="text" name="question" size="50" required class="text-field">
              </label>
            </p>
            <p>
              <label>Max votes: 
                <input type="number" name="max_votes" value="1" min="1" required class="number-field">
              </label>
            </p>
            <p>
              <label><input type="checkbox" name="is_anonymous" value="1" checked> Anonymous Poll</label>
            </p>

            <p>
              <label>
                <input type="checkbox" id="has_closing" name="has_closing" value="1" 
                    onchange="document.getElementById('closing_at_field').style.display = this.checked ? 'block' : 'none';">
                Set closing date
              </label>
            </p>
            <div id="closing_at_field" style="display: none;">
              <label>
                Closing Date/Time:<br>
                <input type="datetime-local" name="closing_at" class="text-field" value="<?php echo date('Y-m-d', strtotime('+14 days'))."T23:59:59"; ?>">
              </label>
            </div>
            
            <p>
              <label>Initial Options (one per line):<br>
                <textarea name="initial_options" rows="5" cols="50" placeholder="Option A
Option B
..." class="textarea"></textarea>
              </label>
            </p>
            <button type="submit" class="button">Create Poll</button>
        </form>
    </div>
    <?php

    // Show 10 most recent polls (paged)
    $page = (int)($_GET['page'] ?? 1);
    $page = max($page,1);
    $limit = 10;
    $offset = ($page-1)*$limit;

    $countTotal = $pdo->query("SELECT COUNT(*) FROM polls")->fetchColumn();
    $stmt = $pdo->prepare("SELECT * FROM polls ORDER BY created_at DESC LIMIT :ofs, :lim");
    $stmt->bindValue(':ofs', $offset, PDO::PARAM_INT);
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    $polls = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach($polls as $poll) {
        renderPoll($pdo, $poll, $currentUserId, /*showBackLink=*/false);
    }

    // pagination
    $totalPages = ceil($countTotal / $limit);
    echo "<div class='pagination'>Page: ";
    for($i=1; $i<=$totalPages; $i++){
        if($i==$page){
            echo " <strong>$i</strong> ";
        } else {
            echo " <a href='?page=$i'>$i</a> ";
        }
    }
    echo "</div>";
}

function showPollDetail($pdo, $pollId, $currentUserId) {
    $stmt = $pdo->prepare("SELECT * FROM polls WHERE id=:id");
    $stmt->execute([':id'=>$pollId]);
    $poll = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$poll) {
        echo "<p>Poll not found.</p>";
        return;
    }
    renderPoll($pdo, $poll, $currentUserId, /*showBackLink=*/true);
}

function processLabel($label) {
    // Regex to match URLs that start with http, https, or ftp
    $urlPattern = '/((?:https?:\/\/|ftp:\/\/)\S+)/i';
    return preg_replace_callback($urlPattern, function ($matches) {
        $url = $matches[0];
        $title = fetchURLTitle($url); // See next section for implementation
        // Return an anchor with the title and an icon
        return '<a href="' . htmlspecialchars($url) . '" target="_blank" class="link_icon">'
            . htmlspecialchars($title) . ' 🔗</a>';
    }, $label);
}

function fetchURLTitle($url) {
    // Validate URL
    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return $url;
    }

    // Connect to Redis
    $redis = new Redis();
    $redisAvailable = false;
    try {
        $redis->connect('redis', 6379);
        $redisAvailable = true;
    } catch (Exception $e) {
        error_log("Could not connect to Redis: " . $e->getMessage());
    }
    
    // Cache key for this URL
    $cacheKey = 'poll_title_cache_' . md5($url);
    if ($redisAvailable) {
        $cached = $redis->get($cacheKey);
        if ($cached !== false) {
            return $cached;
        }
    }
    
    // Fetch title using cURL
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $html = curl_exec($ch);
    curl_close($ch);
    
    $title = $url; // Fallback to raw URL
    if ($html && preg_match('/<title>(.*?)<\/title>/is', $html, $matches)) {
        $title = trim($matches[1]);
    }
    
    // Cache the title for 30 days if possible
    if ($redisAvailable) {
        $redis->setex($cacheKey, 60 * 60 * 24 * 30, $title);
    }
    return $title;
}


function renderPoll($pdo, $poll, $currentUserId, $showBackLink) {
    $pollId     = $poll['id'];
    $question   = $poll['question'];
    $maxVotes   = (int)$poll['max_votes'];
    $isAnon     = (bool)$poll['is_anonymous'];
    $pollOwner  = $poll['user_id'];

    // Possibly fetch poll creator name
    $creatorName = null;
    if (!$isAnon || ($pollOwner == $currentUserId)) {
        if ($pollOwner) {
            $stmtUser = $pdo->prepare("SELECT name FROM users WHERE id=:id");
            $stmtUser->execute([':id'=>$pollOwner]);
            $uRow = $stmtUser->fetch(PDO::FETCH_ASSOC);
            if ($uRow) {
                $creatorName = $uRow['name'];
            }
        }
    }

    // Link to poll detail
    $linkToDetail = "?action=view_poll&id={$pollId}";
    
    // Options + votes
    $sql = "
     SELECT 
       o.id AS option_id,
       o.option_text,
       o.user_id AS option_creator,
       COALESCE(r.cnt,0) AS vote_count
     FROM poll_options o
     LEFT JOIN (
       SELECT option_id, COUNT(*) AS cnt
       FROM poll_responses
       WHERE poll_id=:pid
       GROUP BY option_id
     ) r ON o.id=r.option_id
     WHERE o.poll_id=:pid
     ORDER BY vote_count DESC, option_id ASC
    ";
    $stmtOpt = $pdo->prepare($sql);
    $stmtOpt->execute([':pid'=>$pollId]);
    $options = $stmtOpt->fetchAll(PDO::FETCH_ASSOC);

    // Which options this user voted for
    $vstmt = $pdo->prepare("
       SELECT option_id FROM poll_responses 
       WHERE poll_id=:pid AND user_id=:uid
    ");
    $vstmt->execute([':pid'=>$pollId, ':uid'=>$currentUserId]);
    $userVotes = $vstmt->fetchAll(PDO::FETCH_COLUMN);

    // Sum votes for bar chart
    $sumVotes = 0;
    foreach($options as $op) {
        $sumVotes += $op['vote_count'];
    }
    $sumVotes = max($sumVotes, 1);

    echo "<div class='poll-container'>";
    echo "<h3>";
    if (!$showBackLink) {
        // on home page
        echo "<a href='{$linkToDetail}'>".htmlspecialchars($question)."</a>";
    } else {
        // detail page
        echo htmlspecialchars($question)." &nbsp;|&nbsp; <a href='/' class='back-link'>Back to Home</a>";
    }
    echo "</h3>";
    
    // Poll creator
    if ($creatorName !== null) {
        echo "<p class='creator'><small>Created by: ".htmlspecialchars($creatorName)."</small></p>";
    }

    echo "<p class='max-votes'>Select".($maxVotes>1?" at most":"")." {$maxVotes} item".($maxVotes>1?"s":"")."</p>";

    if (!empty($poll['closing_at'])) {
        $now = new DateTime();
        $closing = new DateTime($poll['closing_at']);
        if ($closing > $now) {
            $interval = $now->diff($closing);
            // Choose the largest nonzero unit:
            if ($interval->y > 0) {
                $timeStr = "in " . $interval->y . " year" . ($interval->y > 1 ? "s" : "");
            } elseif ($interval->m > 0) {
                $timeStr = "in " . $interval->m . " month" . ($interval->m > 1 ? "s" : "");
            } elseif ($interval->d > 0) {
                $timeStr = "in " . $interval->d . " day" . ($interval->d > 1 ? "s" : "");
            } elseif ($interval->h > 0) {
                $timeStr = "in " . $interval->h . " hour" . ($interval->h > 1 ? "s" : "");
            } elseif ($interval->i > 0) {
                $timeStr = "in " . $interval->i . " minute" . ($interval->i > 1 ? "s" : "");
            } else {
                $timeStr = "in " . $interval->s . " second" . ($interval->s > 1 ? "s" : "");
            }
            echo "<p class='closing-info' title='Closes at " . $closing->format('Y-m-d H:i:s') . "'>Closes {$timeStr}</p>";
        } else {
            echo "<p class='closing-info'>Closed</p>";
        }
    }


    // Delete poll if user can
    if (empty($pollOwner) || $pollOwner == $currentUserId) {
        echo "<p>
        <a 
           href='?action=delete_poll&id={$pollId}' 
           class='delete-link' 
           onclick='return confirm(\"Delete this poll?\")'
        >
          [Delete Poll]
        </a>
        </p>";
    }

    // Render each option
    $pollClass = "poll".$pollId;
    foreach($options as $opt) {
        $optId       = $opt['option_id'];
        $optText     = processLabel(htmlspecialchars($opt['option_text']));
        $optCreator  = $opt['option_creator'];
        $voteCount   = $opt['vote_count'];
        $checked     = in_array($optId, $userVotes);
        $sumPct      = round(($voteCount/$sumVotes)*100,1);

        // Option creator name if needed
        $optCreatorName = null;
        if ($optCreator && (!$isAnon || $optCreator == $currentUserId)) {
            $uStmt = $pdo->prepare("SELECT name FROM users WHERE id=:id");
            $uStmt->execute([':id'=>$optCreator]);
            $tmp = $uStmt->fetch(PDO::FETCH_ASSOC);
            if ($tmp) {
                $optCreatorName = $tmp['name'];
            }
        } elseif (!$optCreator && (!$isAnon || $pollOwner == $currentUserId)) {
            $optCreatorName = "[none]";
        }

        echo "<div class='option-row {$pollClass}'>";
        // The checkbox
        if ($maxVotes == 1) {
            $type = "radio";
            $className = "vote-radio"; 
            // All radios in this poll share the same name
            $nameAttr = "name='poll_{$pollId}'";
        } else {
            $type = "checkbox";
            $className = "vote-check";
            $nameAttr = ""; // each checkbox stands alone
        }

        // Mark checked or not
        $ch = $checked ? "checked" : "";

        $isClosed = false;
        if (!empty($poll['closing_at'])) {
            $now = new DateTime();
            $closing = new DateTime($poll['closing_at']);
            if ($now > $closing) {
                $isClosed = true;
            }
        }
        
        $disabledAttr = $isClosed ? "disabled" : "";
        // Then, when outputting the input element:
        echo "<input type='{$type}' 
                     class='{$className}' 
                     data-pollid='{$pollId}' 
                     data-optid='{$optId}' 
                     id='option_{$pollId}_{$optId}' 
                     {$nameAttr}
                     {$ch} {$disabledAttr}>";
        echo "<label for='option_{$pollId}_{$optId}'>";
        echo $optText;
        echo "</label>";

        // If we know the option's creator
        if ($optCreatorName !== null) {
            echo " <small class='opt-creator'>(by ".htmlspecialchars($optCreatorName).")</small>";
        }

        // Possibly a delete [x]
        $canDelete = false;
        if ($pollOwner == $currentUserId || $optCreator == $currentUserId || empty($optCreator)) {
            // Check if other users have voted
            $countOthersStmt = $pdo->prepare("
                SELECT COUNT(*) FROM poll_responses
                WHERE option_id=:oid AND user_id<>:uid
            ");
            $countOthersStmt->execute([':oid'=>$optId, ':uid'=>$currentUserId]);
            $others = $countOthersStmt->fetchColumn();
            if ($others == 0) {
                $canDelete = true;
            }
        }
        if ($canDelete) {
            echo "<a href='?action=delete_option&opt_id={$optId}&poll_id={$pollId}' 
                   class='delete-link' 
                   onclick='return confirm(\"Delete this option?\")'
                  >[x]</a>";
        }

        // BAR first
        echo "<div class='bar-holder'>";
        echo "<div class='bar' style='width:{$sumPct}%;'></div>";
        echo "</div>";

        // Then votes/percentage
        echo "<div class='votes-info'>";
        echo "{$voteCount} vote".($voteCount==1?"":"s")." ({$sumPct}%)";

        // If poll not anonymous, show who voted
        if (!$isAnon && $voteCount > 0) {
            $vstmt2 = $pdo->prepare("
                SELECT u.name
                FROM poll_responses r
                JOIN users u ON r.user_id=u.id
                WHERE r.poll_id = :pid AND r.option_id = :oid
            ");
            $vstmt2->execute([':pid'=>$pollId, ':oid'=>$optId]);
            $voters = $vstmt2->fetchAll(PDO::FETCH_COLUMN);
            if ($voters) {
                $votersList = implode(", ", array_map('htmlspecialchars', $voters));
                echo "<br><small class='voted-by'>Voted by: {$votersList}</small>";
            }
        }
        echo "</div>";

        echo "</div>"; // end option-row
    }

    // Form to add an option
    if (!$isClosed) { ?>
        <form method="POST" class="add-option-form">
            <input type="hidden" name="action" value="add_option">
            <input type="hidden" name="poll_id" value="<?php echo $pollId; ?>">
            <input type="text" name="new_option_text" placeholder="Add new option..." class="text-field">
            <button type="submit" class="button">Add Option</button>
        </form>
    <?php }

    // If single-choice, show a "Remove my vote" button if user has voted
    if ($maxVotes == 1) {
        $vstmtC = $pdo->prepare("SELECT COUNT(*) FROM poll_responses WHERE poll_id=:pid AND user_id=:uid");
        $vstmtC->execute([':pid'=>$pollId, ':uid'=>$currentUserId]);
        $userVoteCount = $vstmtC->fetchColumn();
        if ($userVoteCount > 0 && !$isClosed) {
            ?>
            <form method="POST" class="remove-vote-form">
                <input type="hidden" name="action" value="remove_vote">
                <input type="hidden" name="poll_id" value="<?php echo $pollId; ?>">
                <button type="submit" class="button">Remove my vote</button>
            </form>
            <?php
        }
    }

    echo "</div>";

    // JS to limit checkboxes
    echo "<script>setupMaxVotes({$pollId}, {$maxVotes});</script>";
}
?>
</body>
</html>
