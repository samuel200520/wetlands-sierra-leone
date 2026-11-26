
<?php
require_once __DIR__ . "/auth.php";

if (empty($_SESSION["admin_csrf_token"])) {
    $_SESSION["admin_csrf_token"] = bin2hex(random_bytes(32));
}

$error = "";
$editEvent = null;
$newImagePath = null;

function validEventDate($value) {
    $date = DateTimeImmutable::createFromFormat(
        "!Y-m-d\TH:i",
        $value
    );

    return $date &&
        $date->format("Y-m-d\TH:i") === $value;
}

// Handle create, update and delete actions
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";
    $action = $_POST["action"] ?? "";

    if (
        !is_string($token) ||
        !hash_equals($_SESSION["admin_csrf_token"], $token)
    ) {
        $error = "Invalid request. Refresh the page.";

    } elseif (in_array($action, ["create", "update"], true)) {

        $title = trim($_POST["title"] ?? "");
        $description = trim($_POST["description"] ?? "");
        $dateInput = trim($_POST["event_date"] ?? "");
        $location = trim($_POST["location"] ?? "");
        $imagePath = null;

        $eventId = filter_input(
            INPUT_POST,
            "event_id",
            FILTER_VALIDATE_INT
        );

        if (
            $title === "" ||
            $description === "" ||
            $dateInput === "" ||
            $location === ""
        ) {
            $error = "Please complete all event fields.";

        } elseif (
            mb_strlen($title) > 150 ||
            mb_strlen($location) > 150
        ) {
            $error = "Event title or location is too long.";

        } elseif (mb_strlen($description) > 10000) {
            $error = "Description must be under 10000 characters.";

        } elseif (!validEventDate($dateInput)) {
            $error = "Please provide a valid event date and time.";

        } elseif ($action === "update" && !$eventId) {
            $error = "Invalid event ID.";

        } else {

            $eventDate = str_replace("T", " ", $dateInput) . ":00";
            if ($action === "update") {
                $oldStmt = mysqli_prepare($conn, "SELECT image_path FROM events WHERE id = ? LIMIT 1");
                mysqli_stmt_bind_param($oldStmt, "i", $eventId);
                mysqli_stmt_execute($oldStmt);
                $oldRow = mysqli_fetch_assoc(mysqli_stmt_get_result($oldStmt));
                mysqli_stmt_close($oldStmt);
                if (!$oldRow) $error = "Event not found.";
                else $imagePath = $oldRow["image_path"];
            }
            if ($error === "" && isset($_FILES["event_image"]) && $_FILES["event_image"]["error"] !== UPLOAD_ERR_NO_FILE) {
                $file = $_FILES["event_image"];
                if ($file["error"] !== UPLOAD_ERR_OK || $file["size"] > 3 * 1024 * 1024 || $file["size"] <= 0) {
                    $error = "Image must be under 3 MB.";
                } else {
                    $info = @getimagesize($file["tmp_name"]);
                    $allowed = [IMAGETYPE_JPEG => "jpg", IMAGETYPE_PNG => "png", IMAGETYPE_WEBP => "webp"];
                    if (!$info || !isset($allowed[$info[2]])) {
                        $error = "Please select a JPG, PNG or WebP image.";
                    } else {
                        $dir = dirname(__DIR__) . "/uploads/events";
                        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                            $error = "Unable to create the event image folder.";
                        } else {
                            $name = "event_" . bin2hex(random_bytes(16)) . "." . $allowed[$info[2]];
                            $newImagePath = "uploads/events/" . $name;
                            if (!move_uploaded_file($file["tmp_name"], $dir . "/" . $name)) {
                                $newImagePath = null;
                                $error = "Unable to upload the event image.";
                            } else $imagePath = $newImagePath;
                        }
                    }
                }
            }
            if ($error === "") {

            if ($action === "create") {

                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO events
                     (title, description, event_date,
                      location, created_by, image_path)
                     VALUES (?, ?, ?, ?, ?, ?)"
                );

                $adminId = (int)$admin_user["id"];

                mysqli_stmt_bind_param(
                    $stmt,
                    "ssssis",
                    $title,
                    $description,
                    $eventDate,
                    $location,
                    $adminId,
                    $imagePath
                );

            } else {

                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE events
                     SET title = ?,
                         description = ?,
                         event_date = ?,
                         location = ?,
                         image_path = ?
                     WHERE id = ?"
                );

                mysqli_stmt_bind_param(
                    $stmt,
                    "sssssi",
                    $title,
                    $description,
                    $eventDate,
                    $location,
                    $imagePath,
                    $eventId
                );
            }

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);
                if ($action === "update" && $newImagePath && !empty($oldRow["image_path"])) {
                    $oldImage = $oldRow["image_path"];
                    if (preg_match('~^uploads/events/[a-zA-Z0-9_.-]+$~', $oldImage)) {
                        $oldAbsolute = dirname(__DIR__) . "/" . $oldImage;
                        if (is_file($oldAbsolute)) @unlink($oldAbsolute);
                    }
                }

                $message = $action === "create"
                    ? "created"
                    : "updated";

                header("Location: events.php?success=" . $message);
                exit();
            }

            $error = "Unable to save event.";
            mysqli_stmt_close($stmt);
            }
            if ($error !== "" && $newImagePath) {
                @unlink(dirname(__DIR__) . "/" . $newImagePath);
                $newImagePath = null;
            }
        }

    } elseif ($action === "delete") {

        $eventId = filter_input(
            INPUT_POST,
            "event_id",
            FILTER_VALIDATE_INT
        );

        if (!$eventId) {
            $error = "Invalid event ID.";
        } else {

            $imgStmt = mysqli_prepare($conn, "SELECT image_path FROM events WHERE id = ? LIMIT 1");
            mysqli_stmt_bind_param($imgStmt, "i", $eventId);
            mysqli_stmt_execute($imgStmt);
            $imageRow = mysqli_fetch_assoc(mysqli_stmt_get_result($imgStmt));
            mysqli_stmt_close($imgStmt);
            // Remove registrations before deleting an event.
            // Both changes must succeed together.
            mysqli_begin_transaction($conn);

            try {
                $stmt = mysqli_prepare(
                    $conn,
                    "DELETE FROM event_registrations
                     WHERE event_id = ?"
                );

                mysqli_stmt_bind_param(
                    $stmt,
                    "i",
                    $eventId
                );

                if (!mysqli_stmt_execute($stmt)) {
                    throw new Exception(
                        "Unable to remove event registrations."
                    );
                }

                mysqli_stmt_close($stmt);

                $stmt = mysqli_prepare(
                    $conn,
                    "DELETE FROM events WHERE id = ?"
                );

                mysqli_stmt_bind_param(
                    $stmt,
                    "i",
                    $eventId
                );

                if (!mysqli_stmt_execute($stmt)) {
                    throw new Exception(
                        "Unable to delete event."
                    );
                }

                mysqli_stmt_close($stmt);

                mysqli_commit($conn);
                $deletedImage = $imageRow["image_path"] ?? "";
                if (preg_match('~^uploads/events/[a-zA-Z0-9_.-]+$~', $deletedImage)) {
                    $deletedFile = dirname(__DIR__) . "/" . $deletedImage;
                    if (is_file($deletedFile)) @unlink($deletedFile);
                }

                header("Location: events.php?success=deleted");
                exit();

            } catch (Throwable $exception) {

                mysqli_rollback($conn);
                error_log($exception->getMessage());

                $error = "Unable to delete the event.";
            }
        }

    } else {
        $error = "Unknown action.";
    }
}

// Load an event for editing
$editId = filter_input(
    INPUT_GET,
    "edit",
    FILTER_VALIDATE_INT
);

if ($editId) {

    $stmt = mysqli_prepare(
        $conn,
        "SELECT id, title, description,
                event_date, location, image_path
         FROM events
         WHERE id = ?"
    );

    mysqli_stmt_bind_param($stmt, "i", $editId);
    mysqli_stmt_execute($stmt);

    $editEvent = mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmt)
    );

    mysqli_stmt_close($stmt);

    if (!$editEvent) {
        $error = "Event not found.";
    }
}

// Get all events with registration counts
$result = mysqli_query(
    $conn,
    "SELECT
        e.id,
        e.title,
        e.description,
        e.event_date,
        e.location,
        e.image_path,
        COUNT(er.id) AS registrations
     FROM events e
     LEFT JOIN event_registrations er
       ON er.event_id = e.id
      AND er.status IN ('registered', 'attended')
     GROUP BY
        e.id, e.title, e.description,
        e.event_date, e.location, e.image_path
     ORDER BY e.event_date DESC, e.id DESC"
);

$events = mysqli_fetch_all(
    $result,
    MYSQLI_ASSOC
);

$successMessages = [
    "created" => "Event created successfully!",
    "updated" => "Event updated successfully!",
    "deleted" => "Event deleted successfully!"
];

$success = $_GET["success"] ?? "";
$successMessage = $successMessages[$success] ?? "";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Manage Events | Wetlands Sierra Leone</title>

    <link rel="stylesheet" href="../style.css?v=39">
</head>

<body class="admin-page">

<header class="admin-header">

    <img src="../logo.png"
         alt="Wetlands Sierra Leone Logo"
         width="80">

    <h1>Wetlands Sierra Leone</h1>
    <p>Event Management System</p>

    <nav class="admin-nav">
        <a href="dashboard.php">Admin Dashboard</a>
        <a href="members.php">Members</a>
        <a href="events.php">Manage Events</a>
        <a href="../events.php">Member Events</a>
        <a href="../logout.php">Logout</a>
    </nav>

</header>

<main class="admin-container">

    <section class="admin-welcome">

        <h2>Manage Community Events</h2>

        <p>
            Create, update and manage environmental
            events, workshops and conservation activities.
        </p>

    </section>

    <?php if ($successMessage !== ""): ?>

        <div class="admin-alert-success">
            <?php echo adminEscape($successMessage); ?>
        </div>

    <?php endif; ?>

    <?php if ($error !== ""): ?>

        <div class="admin-alert-error">
            <?php echo adminEscape($error); ?>
        </div>

    <?php endif; ?>

    <!-- CREATE OR EDIT EVENT -->

    <section class="admin-event-form">

        <h2>
            <?php echo $editEvent
                ? "Edit Event"
                : "Create New Event"; ?>
        </h2>

        <form method="POST" action="events.php" enctype="multipart/form-data">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo adminEscape(
                    $_SESSION["admin_csrf_token"]
                ); ?>">

            <input
                type="hidden"
                name="action"
                value="<?php echo $editEvent
                    ? "update"
                    : "create"; ?>">

            <?php if ($editEvent): ?>

                <input
                    type="hidden"
                    name="event_id"
                    value="<?php echo (int)$editEvent["id"]; ?>">

            <?php endif; ?>

            <label for="title">Event Title</label>

            <input
                type="text"
                id="title"
                name="title"
                maxlength="150"
                placeholder="e.g. Community Mangrove Cleanup"
                value="<?php echo adminEscape(
                    $editEvent["title"] ?? ""
                ); ?>"
                required>

            <label for="description">Description</label>

            <textarea
                id="description"
                name="description"
                rows="5"
                maxlength="10000"
                placeholder="Describe the event..."
                required><?php echo adminEscape(
                    $editEvent["description"] ?? ""
                ); ?></textarea>

            <label for="event_date">Event Date and Time</label>

            <input
                type="datetime-local"
                id="event_date"
                name="event_date"
                value="<?php echo $editEvent
                    ? adminEscape(
                        date(
                            "Y-m-d\TH:i",
                            strtotime($editEvent["event_date"])
                        )
                    )
                    : ""; ?>"
                required>

            <label for="location">Location</label>

            <input
                type="text"
                id="location"
                name="location"
                maxlength="150"
                placeholder="e.g. Aberdeen Creek, Freetown"
                value="<?php echo adminEscape(
                    $editEvent["location"] ?? ""
                ); ?>"
                required>

            <label for="event_image">Event cover image (optional)</label>
            <input type="file" id="event_image" name="event_image" accept="image/jpeg,image/png,image/webp">
            <p class="admin-event-image-hint">JPG, PNG or WebP, maximum 3 MB. Leave empty to keep the current image when editing.</p>
            <?php if ($editEvent && !empty($editEvent["image_path"])): ?>
                <img class="admin-event-image-preview" src="../<?= adminEscape($editEvent["image_path"]) ?>" alt="Current event image">
            <?php endif; ?>

            <div class="admin-event-actions">

                <button type="submit">
                    <?php echo $editEvent
                        ? "Update Event"
                        : "Create Event"; ?>
                </button>

                <?php if ($editEvent): ?>

                    <a href="events.php">
                        Cancel Editing
                    </a>

                <?php endif; ?>

            </div>

        </form>

    </section>

    <!-- EVENT LIST -->

    <section class="admin-recent">

        <h2>
            All Events (<?php echo count($events); ?>)
        </h2>

        <div class="admin-table-wrap">

            <table class="admin-table">

                <thead>
                    <tr>
                        <th>Event</th>
                        <th>Date & Time</th>
                        <th>Location</th>
                        <th>Registrations</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!$events): ?>

                    <tr>
                        <td colspan="5">
                            No events created yet.
                        </td>
                    </tr>

                <?php endif; ?>

                <?php foreach ($events as $event): ?>

                    <tr>

                        <td>
                            <?php if (!empty($event["image_path"])): ?>
                                <img class="admin-event-image-thumb" src="../<?= adminEscape($event["image_path"]) ?>" alt="Event cover">
                            <?php endif; ?>
                            <strong>
                                <?php echo adminEscape(
                                    $event["title"]
                                ); ?>
                            </strong>

                            <p class="admin-event-description">
                                <?php echo adminEscape(
                                    mb_strimwidth(
                                        $event["description"],
                                        0,
                                        100,
                                        "..."
                                    )
                                ); ?>
                            </p>
                        </td>

                        <td>
                            <?php echo adminEscape(
                                date(
                                    "d M Y, h:i A",
                                    strtotime($event["event_date"])
                                )
                            ); ?>
                        </td>

                        <td>
                            <?php echo adminEscape(
                                $event["location"]
                            ); ?>
                        </td>

                        <td>
                            <?php echo (int)$event["registrations"]; ?>
                        </td>

                        <td>

                            <div class="admin-event-row-actions">

                                <a
                                    href="events.php?edit=<?php
                                        echo (int)$event["id"];
                                    ?>"
                                    class="admin-edit-btn">
                                    Edit
                                </a>

                                <form
                                    method="POST"
                                    action="events.php"
                                    onsubmit="return confirm('Delete this event and all its registrations? This cannot be undone.');">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?php echo adminEscape(
                                            $_SESSION["admin_csrf_token"]
                                        ); ?>">

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="delete">

                                    <input
                                        type="hidden"
                                        name="event_id"
                                        value="<?php echo (int)$event["id"]; ?>">

                                    <button
                                        type="submit"
                                        class="admin-delete-btn">
                                        Delete
                                    </button>

                                </form>

                            </div>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

<footer class="wetland-footer">
    <p class="footer-copy">
        &copy; 2026 Samuel Malikie Siaka |
        Student ID: 905004664 |
        Business Information Technology
    </p>
</footer>

</body>
</html>
