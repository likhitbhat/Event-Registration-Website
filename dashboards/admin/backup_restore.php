<?php
session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';
// Include config.php to get DB constants (like DB_NAME)
include_once '../../backend/config.php'; 

// --- SECURITY CHECK ---
if (!isLoggedIn() || getUserRole() !== 'admin') {
    header("Location: ../../login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$error_message = '';
$success_message = '';

// Define backup path (using a placeholder folder within the project structure)
$BACKUP_DIR = '../../database/backups/'; 
if (!is_dir($BACKUP_DIR)) {
    mkdir($BACKUP_DIR, 0777, true);
}


// --- ACTION HANDLING: TRIGGER BACKUP ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] === 'backup') {
    
    try {
        // --- Simulated Backup Process ---
        // 1. Fetch all table names
        $tables_stmt = $db->query("SHOW TABLES");
        $tables = $tables_stmt->fetchAll(PDO::FETCH_COLUMN);
        
        $backup_content = "-- FESDMIT Database Backup - ". date('Y-m-d H:i:s') . "\n\n";
        $backup_content .= "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n";
        $backup_content .= "START TRANSACTION;\n";
        $backup_content .= "SET time_zone = \"+00:00\";\n\n";
        
        // 2. Iterate through tables and get CREATE and INSERT statements (Simplified)
        foreach ($tables as $table) {
            // Get CREATE TABLE statement
            $create_stmt = $db->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_ASSOC);
            $backup_content .= "DROP TABLE IF EXISTS `$table`;\n";
            $backup_content .= $create_stmt['Create Table'] . ";\n\n";

            // Get INSERT INTO statements (Limited fetch for safety)
            $rows_stmt = $db->query("SELECT * FROM `$table`");
            if ($rows_stmt->rowCount() > 0) {
                $backup_content .= "INSERT INTO `$table` VALUES\n";
                $first_row = true;
                while ($row = $rows_stmt->fetch(PDO::FETCH_NUM)) {
                    // Escape and format values for SQL insert
                    $escaped_values = array_map(function($value) use ($db) {
                        return is_null($value) ? 'NULL' : $db->quote($value);
                    }, $row);

                    $backup_content .= ($first_row ? "" : ",\n") . "(" . implode(', ', $escaped_values) . ")";
                    $first_row = false;
                }
                $backup_content .= ";\n\n";
            }
        }
        
        $backup_content .= "COMMIT;\n\n";
        
        // 3. Write content to a file in the backups directory
        $filename = "db_backup_" . date('Ymd_His') . ".sql";
        if (file_put_contents($BACKUP_DIR . $filename, $backup_content) !== false) {
            $success_message = "Database backup successful! File saved as $filename.";
        } else {
            $error_message = "Failed to write backup file. Check directory permissions ($BACKUP_DIR).";
        }
        
    } catch (PDOException $e) {
        $error_message = "Backup failed due to database read error: " . $e->getMessage();
    }
}


// --- ACTION HANDLING: RESTORE DATABASE ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] === 'restore') {
    $file_input = $_FILES['backup_file'] ?? null;

    if (!$file_input || $file_input['error'] !== UPLOAD_ERR_OK) {
        $error_message = "File upload failed or no file selected.";
    } elseif ($file_input['type'] !== 'application/x-sql' && $file_input['type'] !== 'text/plain' && pathinfo($file_input['name'], PATHINFO_EXTENSION) !== 'sql') {
        $error_message = "Invalid file type. Please upload a .sql file.";
    } else {
        // Read file content
        $sql_to_restore = file_get_contents($file_input['tmp_name']);
        
        // --- Simulated Restore Process ---
        
        try {
            // Split SQL content into individual queries
            $queries = array_filter(array_map('trim', explode(';', $sql_to_restore)));
            
            $db->beginTransaction();
            foreach ($queries as $query) {
                if (!empty($query)) {
                    $db->exec($query);
                }
            }
            $db->commit();
            $success_message = "Database restored successfully from " . htmlspecialchars($file_input['name']) . ".";
            
        } catch (PDOException $e) {
            $db->rollBack();
            $error_message = "Restore failed: An error occurred during SQL execution. " . $e->getMessage();
        }
    }
}

// --- FETCH BACKUP LOGS ---
$backup_logs = [];
if (is_dir($BACKUP_DIR)) {
    $files = array_diff(scandir($BACKUP_DIR, SCANDIR_SORT_DESCENDING), array('.', '..'));
    foreach ($files as $file) {
        if (pathinfo($file, PATHINFO_EXTENSION) === 'sql') {
            $backup_logs[] = [
                'name' => $file,
                'time' => filemtime($BACKUP_DIR . $file)
            ];
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Backup & Restore - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        /* --- Styles for Backup & Restore Page (INLINE CSS) --- */
        
        .backup-page-container {
            max-width: 900px;
            margin: 0 auto;
        }

        .backup-action-panel {
            background-color: #fff;
            border-radius: 10px;
            padding: 30px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
            margin-bottom: 30px;
        }

        .backup-action-panel h2 {
            font-size: 28px;
            color: #333;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #eee;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .backup-description {
            font-size: 15px;
            color: #555;
            margin-bottom: 25px;
            line-height: 1.5;
        }

        .btn-backup {
            background-color: #6200ea; /* Purple */
            color: white;
            padding: 12px 25px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }
        .btn-backup:hover {
            background-color: #4c00b0;
        }

        .btn-restore {
            background-color: #dc3545; /* Red for destructive action */
            color: white;
            padding: 12px 25px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            margin-top: 15px;
        }
        .btn-restore:hover {
            background-color: #c82333;
        }

        .restore-form-group {
            margin-bottom: 20px;
        }

        .restore-form-group input[type="file"] {
            border: 1px solid #ddd;
            padding: 10px;
            border-radius: 8px;
            width: 100%;
            max-width: 350px;
        }

        .backup-log-list {
            list-style: none;
            padding: 0;
            margin-top: 15px;
        }

        .backup-log-item {
            padding: 10px 0;
            border-bottom: 1px dashed #eee;
            font-size: 15px;
            color: #555;
            display: flex;
            justify-content: space-between;
        }
        .backup-log-item:last-child {
            border-bottom: none;
        }

        .alert-error { background-color: #f8d7da; color: #721c24; padding: 15px; border-radius: 8px; }
        .alert-success { background-color: #d4edda; color: #155724; padding: 15px; border-radius: 8px; }

    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar_admin.php'; ?> 

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="backup-page-container">
                <h1 style="font-size: 32px; color: #333; margin-bottom: 20px;">Database Backup & Maintenance</h1>

                <?php if ($success_message): ?>
                    <div class="alert-success" style="margin-bottom: 20px;"><?php echo $success_message; ?></div>
                <?php endif; ?>
                <?php if ($error_message): ?>
                    <div class="alert-error" style="margin-bottom: 20px;"><?php echo $error_message; ?></div>
                <?php endif; ?>

                <div class="backup-action-panel">
                    <h2><i class="fas fa-database"></i> Create New Backup</h2>
                    <p class="backup-description">Generate a full SQL backup file for the FESdmIT database. It is strongly recommended to backup before any major system changes.</p>
                    
                    <form method="POST">
                        <input type="hidden" name="action" value="backup">
                        <button type="submit" class="btn-backup" onclick="this.disabled=true; this.innerText='Processing Backup...'; this.form.submit();">
                            <i class="fas fa-cloud-download-alt"></i> Backup Database Now
                        </button>
                    </form>
                </div>

                <div class="backup-action-panel">
                    <h2><i class="fas fa-undo"></i> Restore Database</h2>
                    <p class="backup-description">Upload a valid SQL backup file to restore the database to a previous state. **WARNING: This action is irreversible.**</p>
                    
                    <form method="POST" enctype="multipart/form-data" onsubmit="return confirm('WARNING: Are you absolutely sure you want to proceed with database restoration? ALL current data will be overwritten.')">
                        <input type="hidden" name="action" value="restore">
                        <div class="restore-form-group">
                            <label for="backup_file" style="font-weight: 600;">Select SQL Backup File:</label>
                            <input type="file" id="backup_file" name="backup_file" accept=".sql" required>
                        </div>
                        <button type="submit" class="btn-restore">
                            <i class="fas fa-upload"></i> Execute Restore
                        </button>
                    </form>
                </div>

                <div class="backup-action-panel">
                    <h2><i class="fas fa-history"></i> Recent Backup History</h2>
                    <p class="backup-description">List of available backup files on the server.</p>
                    
                    <ul class="backup-log-list">
                        <?php if (empty($backup_logs)): ?>
                            <li style="color: #999;">No backup files found.</li>
                        <?php else: ?>
                            <?php foreach ($backup_logs as $log): ?>
                                <li class="backup-log-item">
                                    <span><i class="fas fa-file-alt"></i> <?php echo htmlspecialchars($log['name']); ?></span>
                                    <small><?php echo date('Y-m-d H:i:s', $log['time']); ?></small>
                                </li>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>
            
            <div style="height: 50px;"></div>
        </div>
    </div>
</body>
</html>