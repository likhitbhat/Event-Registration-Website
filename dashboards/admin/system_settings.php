<?php
session_start();
require_once '../../backend/db_connection.php';
require_once '../../includes/functions.php';

// --- SECURITY CHECK ---
if (!isLoggedIn() || getUserRole() !== 'admin') {
    header("Location: ../../login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
$error_message = '';
$success_message = '';
$settings = [];

// --- ACTION HANDLING: UPDATE SETTINGS ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_settings'])) {
    
    try {
        // Fetch all existing setting keys from the form submission
        foreach ($_POST as $key => $value) {
            // Only process keys that are NOT the submit button identifier
            if ($key !== 'update_settings') {
                $setting_key = sanitizeInput($key);
                $setting_value = sanitizeInput($value);

                // Update the setting_value based on the setting_key
                $stmt = $db->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = ?");
                $stmt->execute([$setting_value, $setting_key]);
            }
        }
        $success_message = "System settings updated successfully!";
    } catch (PDOException $e) {
        $error_message = "Update failed: " . $e->getMessage();
    }
}


// --- DATA FETCHING: LOAD ALL SETTINGS ---
try {
    $stmt = $db->query("SELECT setting_key, setting_value, description FROM system_settings ORDER BY setting_key ASC");
    $settings = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error_message .= (empty($error_message) ? "" : " ") . "Error loading settings data: " . $e->getMessage();
}

// Function to determine the input type for the setting form
function getInputFieldType($key) {
    if (strpos($key, 'email') !== false) {
        return 'email';
    } elseif (strpos($key, 'password') !== false) {
        return 'password';
    } elseif (strpos($key, 'url') !== false) {
        return 'url';
    } elseif (strpos($key, 'max_') !== false) {
        return 'number';
    } elseif ($key === 'registration_open') {
        return 'select'; // Use a special type for boolean toggle
    }
    return 'text';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings - FESdmIT</title>
    
    <link rel="icon" type="image/png" href="../../frontend/assets/images/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    
    <link rel="stylesheet" href="../../frontend/css/dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        /* Reusing and adapting existing admin/organizer styles */
        .settings-container {
            max-width: 800px;
            margin: 0 auto;
        }
        
        .settings-header h1 {
            font-size: 32px;
            color: #333;
            margin-bottom: 5px;
        }

        .settings-form-panel {
            background-color: #fff;
            border-radius: 10px;
            padding: 30px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
            margin-bottom: 30px;
        }

        .settings-form-panel h2 {
            font-size: 24px;
            color: #6200ea;
            margin-bottom: 20px;
            border-bottom: 2px solid #eee;
            padding-bottom: 10px;
        }

        .settings-group {
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 1px dashed #eee;
        }
        
        .settings-group:last-child {
            border-bottom: none;
        }

        .settings-group label {
            display: block;
            font-size: 16px;
            color: #333;
            font-weight: 600;
            margin-bottom: 5px;
        }

        .settings-group p {
            font-size: 13px;
            color: #777;
            margin: 0 0 10px 0;
        }

        .settings-group input, .settings-group select {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 16px;
            max-width: 400px;
        }
        
        .btn-save-settings {
            padding: 12px 30px;
            background-color: #6200ea;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.3s;
            margin-top: 20px;
        }
        .btn-save-settings:hover {
            background-color: #4c00b0;
        }
    </style>
</head>
<body>

    <div class="dashboard-container">
        <?php include '../../frontend/components/sidebar_admin.php'; ?> 

        <div class="main-content">
            <?php include '../../frontend/components/header_dashboard.php'; ?>
            
            <div class="settings-container">
                <div class="settings-header">
                    <h1>System Settings</h1>
                    <p style="color: #777;">Manage platform configuration variables and site-wide features.</p>
                </div>

                <?php if ($success_message): ?>
                    <div class="alert alert-success" style="margin-bottom: 20px;"><?php echo $success_message; ?></div>
                <?php endif; ?>
                <?php if ($error_message): ?>
                    <div class="alert alert-error" style="margin-bottom: 20px;"><?php echo $error_message; ?></div>
                <?php endif; ?>

                <div class="settings-form-panel">
                    <h2>Platform Configuration</h2>
                    <form method="POST">
                        <input type="hidden" name="update_settings" value="1">
                        
                        <?php if (empty($settings)): ?>
                            <p style="text-align: center; color: #777;">No settings found in the database.</p>
                        <?php else: ?>
                            <?php foreach ($settings as $setting): 
                                $key = htmlspecialchars($setting['setting_key']);
                                $description = htmlspecialchars($setting['description']);
                                $value = htmlspecialchars($setting['setting_value']);
                                $input_type = getInputFieldType($setting['setting_key']);
                            ?>
                                <div class="settings-group">
                                    <label for="<?php echo $key; ?>"><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $setting['setting_key']))); ?></label>
                                    <p><?php echo $description; ?></p>
                                    
                                    <?php if ($input_type === 'select'): ?>
                                        <select id="<?php echo $key; ?>" name="<?php echo $key; ?>">
                                            <option value="1" <?php echo ($value == '1') ? 'selected' : ''; ?>>Open (1)</option>
                                            <option value="0" <?php echo ($value == '0') ? 'selected' : ''; ?>>Closed (0)</option>
                                        </select>
                                    <?php else: ?>
                                        <input type="<?php echo $input_type; ?>" id="<?php echo $key; ?>" name="<?php echo $key; ?>" value="<?php echo $value; ?>">
                                    <?php endif; ?>

                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>

                        <button type="submit" class="btn-save-settings">Save All Settings</button>
                    </form>
                </div>
                
            </div>
            
            <div style="height: 50px;"></div>
        </div>
    </div>
</body>
</html>