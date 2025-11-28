-- Create Database
CREATE DATABASE IF NOT EXISTS fesdmit;
USE fesdmit;

-- Users Table (for all roles: Admin, Organizer, Student)
CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'organizer', 'student') NOT NULL,
    phone VARCHAR(20),
    college VARCHAR(100),
    profile_image VARCHAR(255),
    status ENUM('pending', 'approved', 'rejected', 'banned') DEFAULT 'pending',
    email_verified BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_email (email),
    INDEX idx_role (role),
    INDEX idx_status (status)
);

-- Events Table
CREATE TABLE events (
    id INT PRIMARY KEY AUTO_INCREMENT,
    title VARCHAR(200) NOT NULL,
    description TEXT,
    category ENUM('technical', 'cultural', 'sports', 'workshop', 'seminar', 'competition') NOT NULL,
    event_date DATE NOT NULL,
    event_time TIME NOT NULL,
    end_date DATE,
    end_time TIME,
    venue VARCHAR(200) NOT NULL,
    max_participants INT,
    current_participants INT DEFAULT 0,
    registration_fee DECIMAL(10,2) DEFAULT 0.00,
    image_url VARCHAR(255),
    status ENUM('draft', 'pending', 'approved', 'rejected', 'completed', 'cancelled') DEFAULT 'draft',
    organizer_id INT NOT NULL,
    created_by INT NOT NULL, -- User ID who created the event
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (organizer_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_category (category),
    INDEX idx_event_date (event_date),
    INDEX idx_status (status),
    INDEX idx_organizer (organizer_id)
);

-- Event Registrations Table
CREATE TABLE event_registrations (
    id INT PRIMARY KEY AUTO_INCREMENT,
    event_id INT NOT NULL,
    student_id INT NOT NULL,
    registration_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    payment_status ENUM('pending', 'paid', 'failed', 'refunded') DEFAULT 'pending',
    payment_amount DECIMAL(10,2),
    payment_id VARCHAR(100),
    attendance_status ENUM('absent', 'present') DEFAULT 'absent',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_event_student (event_id, student_id),
    INDEX idx_payment_status (payment_status),
    INDEX idx_student (student_id)
);

-- Payments Table
CREATE TABLE payments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    registration_id INT NOT NULL,
    student_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_method ENUM('card', 'upi', 'netbanking', 'wallet') NOT NULL,
    transaction_id VARCHAR(100) UNIQUE,
    status ENUM('pending', 'success', 'failed', 'refunded') DEFAULT 'pending',
    payment_date TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (registration_id) REFERENCES event_registrations(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_transaction_id (transaction_id),
    INDEX idx_status (status)
);

-- Winners Table
CREATE TABLE winners (
    id INT PRIMARY KEY AUTO_INCREMENT,
    event_id INT NOT NULL,
    student_id INT NOT NULL,
    position ENUM('first', 'second', 'third', 'participant') NOT NULL,
    prize_details TEXT,
    announced_by INT NOT NULL, -- Organizer/Admin ID
    announced_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (announced_by) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_event_position (event_id, position),
    INDEX idx_event_id (event_id)
);

-- Feedback Table
CREATE TABLE feedback (
    id INT PRIMARY KEY AUTO_INCREMENT,
    event_id INT NOT NULL,
    student_id INT NOT NULL,
    rating INT CHECK (rating >= 1 AND rating <= 5),
    comments TEXT,
    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_event_student_feedback (event_id, student_id),
    INDEX idx_event_id (event_id),
    INDEX idx_rating (rating)
);

-- Notifications Table
CREATE TABLE notifications (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    type ENUM('info', 'success', 'warning', 'error') DEFAULT 'info',
    is_read BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_is_read (is_read)
);

-- Organizer Applications Table (for organizer approval workflow)
CREATE TABLE organizer_applications (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    application_text TEXT,
    status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    reviewed_by INT, -- Admin ID
    reviewed_at TIMESTAMP NULL,
    admin_notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_status (status)
);

-- System Settings Table
CREATE TABLE system_settings (
    id INT PRIMARY KEY AUTO_INCREMENT,
    setting_key VARCHAR(100) UNIQUE NOT NULL,
    setting_value TEXT,
    description TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Insert Default Admin User
INSERT INTO users (name, email, password, role, college, status) 
VALUES (
    'System Admin', 
    'admin@fesdmit.com', 
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', -- password: password
    'admin', 
    'FESDMIT College', 
    'approved'
);

-- Insert System Settings
INSERT INTO system_settings (setting_key, setting_value, description) VALUES
('site_name', 'FESDMIT', 'Website Name'),
('site_description', 'Fest Event Management System', 'Website Description'),
('admin_email', 'admin@fesdmit.com', 'Admin Contact Email'),
('max_event_images_size', '5242880', 'Maximum event image size in bytes (5MB)'),
('registration_open', '1', 'Whether event registration is open globally');

-- Sample Data for Testing (Optional)
INSERT INTO users (name, email, password, role, phone, college, status) VALUES
('John Organizer', 'organizer@fesdmit.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'organizer', '9876543210', 'FESDMIT College', 'approved'),
('Alice Student', 'student@fesdmit.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student', '9876543211', 'FESDMIT College', 'approved'),
('Bob Wilson', 'bob@fesdmit.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student', '9876543212', 'FESDMIT College', 'approved');

INSERT INTO organizer_applications (user_id, application_text, status) VALUES
(2, 'I would like to organize technical events for the college fest.', 'approved');

INSERT INTO events (title, description, category, event_date, event_time, venue, max_participants, registration_fee, organizer_id, created_by, status) VALUES
('Code Hackathon', '24-hour coding competition with exciting prizes', 'technical', '2024-04-15', '09:00:00', 'Computer Lab Block A', 50, 100.00, 2, 2, 'approved'),
('Dance Battle', 'Inter-college dance competition with multiple categories', 'cultural', '2024-04-16', '14:00:00', 'Main Auditorium', 30, 50.00, 2, 2, 'approved'),
('Robotics Workshop', 'Learn to build and program robots from experts', 'workshop', '2024-04-17', '10:00:00', 'Engineering Lab', 25, 200.00, 2, 2, 'approved');

-- Create database user (optional but recommended for security)
CREATE USER IF NOT EXISTS 'fesdmit_user'@'localhost' IDENTIFIED BY 'secure_password_123';
GRANT ALL PRIVILEGES ON fesdmit.* TO 'fesdmit_user'@'localhost';
FLUSH PRIVILEGES;