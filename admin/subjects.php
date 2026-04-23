<?php
session_start();
include("../config/database.php");

// Check if user is admin
if(!isset($_SESSION['user']) || $_SESSION['user']['role'] != 'Admin'){
    header("Location: ../auth/login.php");
    exit();
}

$admin_name = $_SESSION['user']['fullname'];
$admin_id = $_SESSION['user']['id'];
$success_message = '';
$error_message = '';

// Get admin profile picture
$admin_stmt = $conn->prepare("SELECT profile_picture FROM users WHERE id = ?");
$admin_stmt->execute([$admin_id]);
$admin_data = $admin_stmt->fetch(PDO::FETCH_ASSOC);
$profile_picture = $admin_data['profile_picture'] ?? null;

// Check for session messages
if(isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

if(isset($_SESSION['error_message'])) {
    $error_message = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}

// ============================================
// HANDLE ADD SUBJECT - WITH STRAND VALIDATION
// ============================================
if(isset($_POST['add_subject'])) {
    $subject_name = trim($_POST['subject_name']);
    $grade_id = $_POST['grade_id'];
    $description = trim($_POST['description']);
    $strand = isset($_POST['strand']) ? trim($_POST['strand']) : '';
    
    if(empty($subject_name) || empty($grade_id)) {
        $error_message = "Please fill in all required fields.";
    } 
    else if(($grade_id == 5 || $grade_id == 6) && empty($strand)) {
        $error_message = "Strand is required for Senior High School subjects (Grades 11-12). Please select TVL-Cookery, HUMMS, or GAS.";
    }
    else {
        try {
            if($grade_id == 5 || $grade_id == 6) {
                $check = $conn->prepare("SELECT id FROM subjects WHERE subject_name = ? AND grade_id = ? AND strand = ?");
                $check->execute([$subject_name, $grade_id, $strand]);
            } else {
                $check = $conn->prepare("SELECT id FROM subjects WHERE subject_name = ? AND grade_id = ?");
                $check->execute([$subject_name, $grade_id]);
            }
            
            if($check->rowCount() > 0) {
                $error_message = "Subject with this name already exists for this grade level" . (($grade_id == 5 || $grade_id == 6) ? " and strand." : ".");
            } else {
                if($grade_id == 5 || $grade_id == 6) {
                    $insert = $conn->prepare("INSERT INTO subjects (subject_name, grade_id, description, strand) VALUES (?, ?, ?, ?)");
                    $insert->execute([$subject_name, $grade_id, $description, $strand]);
                } else {
                    $insert = $conn->prepare("INSERT INTO subjects (subject_name, grade_id, description) VALUES (?, ?, ?)");
                    $insert->execute([$subject_name, $grade_id, $description]);
                }
                $success_message = "Subject added successfully!";
            }
        } catch(PDOException $e) {
            $error_message = "Error: " . $e->getMessage();
        }
    }
}

// ============================================
// HANDLE EDIT SUBJECT - WITH STRAND VALIDATION
// ============================================
if(isset($_POST['edit_subject'])) {
    $subject_id = $_POST['subject_id'];
    $subject_name = trim($_POST['subject_name']);
    $grade_id = $_POST['grade_id'];
    $description = trim($_POST['description']);
    $strand = isset($_POST['strand']) ? trim($_POST['strand']) : '';
    
    if(($grade_id == 5 || $grade_id == 6) && empty($strand)) {
        $error_message = "Strand is required for Senior High School subjects.";
    } else {
        try {
            if($grade_id == 5 || $grade_id == 6) {
                $update = $conn->prepare("UPDATE subjects SET subject_name = ?, grade_id = ?, description = ?, strand = ? WHERE id = ?");
                $update->execute([$subject_name, $grade_id, $description, $strand, $subject_id]);
            } else {
                $update = $conn->prepare("UPDATE subjects SET subject_name = ?, grade_id = ?, description = ? WHERE id = ?");
                $update->execute([$subject_name, $grade_id, $description, $subject_id]);
            }
            $success_message = "Subject updated successfully!";
        } catch(PDOException $e) {
            $error_message = "Error: " . $e->getMessage();
        }
    }
}

// ============================================
// HANDLE DELETE SUBJECT
// ============================================
if(isset($_GET['delete'])) {
    $delete_id = $_GET['delete'];
    
    try {
        $delete = $conn->prepare("DELETE FROM subjects WHERE id = ?");
        $delete->execute([$delete_id]);
        
        if($delete->rowCount() > 0) {
            $success_message = "Subject deleted successfully!";
        } else {
            $error_message = "Error deleting subject.";
        }
    } catch(PDOException $e) {
        $error_message = "Error: " . $e->getMessage();
    }
}

// ============================================
// GET FILTER PARAMETERS
// ============================================
$grade_filter = isset($_GET['grade']) ? $_GET['grade'] : '';
$strand_filter = isset($_GET['strand']) ? $_GET['strand'] : '';
$search_query = isset($_GET['search']) ? $_GET['search'] : '';

// Build the query
$query = "
    SELECT s.*, g.grade_name, g.id as grade_id
    FROM subjects s
    JOIN grade_levels g ON s.grade_id = g.id
    WHERE 1=1
";

$params = [];

if(!empty($grade_filter)) {
    $query .= " AND s.grade_id = ?";
    $params[] = $grade_filter;
}

if(!empty($strand_filter) && ($grade_filter == 5 || $grade_filter == 6)) {
    $query .= " AND s.strand = ?";
    $params[] = $strand_filter;
}

if(!empty($search_query)) {
    $query .= " AND (s.subject_name LIKE ?)";
    $params[] = "%$search_query%";
}

$query .= " ORDER BY g.id, s.strand, s.subject_name";

$stmt = $conn->prepare($query);
$stmt->execute($params);
$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Group subjects by grade level AND strand for SHS
$subjects_by_grade_strand = [];
foreach($subjects as $subject) {
    $grade_id = $subject['grade_id'];
    $grade_name = $subject['grade_name'];
    
    if($grade_id == 5 || $grade_id == 6) {
        $strand = $subject['strand'] ?: 'Unspecified';
        if(!isset($subjects_by_grade_strand[$grade_id])) {
            $subjects_by_grade_strand[$grade_id] = [
                'grade_name' => $grade_name,
                'strands' => []
            ];
        }
        if(!isset($subjects_by_grade_strand[$grade_id]['strands'][$strand])) {
            $subjects_by_grade_strand[$grade_id]['strands'][$strand] = [];
        }
        $subjects_by_grade_strand[$grade_id]['strands'][$strand][] = $subject;
    } else {
        if(!isset($subjects_by_grade_strand[$grade_id])) {
            $subjects_by_grade_strand[$grade_id] = [
                'grade_name' => $grade_name,
                'subjects' => []
            ];
        }
        $subjects_by_grade_strand[$grade_id]['subjects'][] = $subject;
    }
}

// Get statistics
$total_subjects_stmt = $conn->prepare("SELECT COUNT(*) as count FROM subjects");
$total_subjects_stmt->execute();
$total_subjects = $total_subjects_stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Get grade levels for filter
$grade_levels_stmt = $conn->prepare("SELECT * FROM grade_levels ORDER BY id");
$grade_levels_stmt->execute();
$grade_levels = $grade_levels_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get subject count per grade
$grade_count_query = "
    SELECT g.id, g.grade_name, COUNT(s.id) as subject_count
    FROM grade_levels g
    LEFT JOIN subjects s ON g.id = s.grade_id
    GROUP BY g.id
    ORDER BY g.id
";
$grade_counts_stmt = $conn->prepare($grade_count_query);
$grade_counts_stmt->execute();
$grade_counts = $grade_counts_stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate JHS and SHS counts
$jhs_count = 0;
$shs_count = 0;
foreach($grade_counts as $gc) {
    if($gc['id'] <= 4) {
        $jhs_count += $gc['subject_count'];
    } else if($gc['id'] >= 5 && $gc['id'] <= 6) {
        $shs_count += $gc['subject_count'];
    }
}

$strand_options = ['TVL-Cookery', 'HUMMS', 'GAS'];
$grade_display_names = ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Subjects Management - PLSNHS</title>
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Base CSS -->
    <link rel="stylesheet" href="css/base.css">
    <!-- Subjects CSS -->
    <link rel="stylesheet" href="css/subjects.css">
    <style>
        /* Additional styles for strand badge */
        .strand-badge {
            display: inline-block;
            background: rgba(216, 198, 65, 0.15);
            color: #d8c641;
            padding: 3px 10px;
            border-radius: 15px;
            font-size: 11px;
            font-weight: 600;
            margin-top: 5px;
        }
        .strand-badge i {
            font-size: 10px;
            margin-right: 3px;
        }
        .description-text {
            display: block;
            font-size: 12px;
            color: #666;
            margin-top: 4px;
        }
        .form-hint {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
        }
        .form-hint i {
            margin-right: 4px;
            color: #0B4F2E;
        }
        
        /* Strand section styles - each strand has its own table */
        .strand-subject-section {
            margin: 15px;
            border: 1px solid #eef2f6;
            border-radius: 16px;
            overflow: hidden;
            background: #fafbfc;
        }
        
        .strand-subject-header {
            background: #f1f5f9;
            padding: 12px 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            cursor: pointer;
            transition: background 0.3s ease;
        }
        
        .strand-subject-header:hover {
            background: #e9ecef;
        }
        
        .strand-subject-header i:first-child {
            font-size: 18px;
            color: #0B4F2E;
        }
        
        .strand-subject-header h4 {
            font-size: 15px;
            font-weight: 600;
            color: #1e293b;
            margin: 0;
            flex: 1;
        }
        
        .strand-subject-header .badge {
            background: #0B4F2E;
            color: white;
            font-size: 11px;
            padding: 2px 8px;
            border-radius: 20px;
        }
        
        .strand-subject-toggle {
            font-size: 14px;
            color: #64748b;
            transition: transform 0.3s ease;
        }
        
        .strand-subject-toggle.rotated {
            transform: rotate(-90deg);
        }
        
        .strand-subject-content {
            transition: all 0.3s ease;
            overflow: hidden;
        }
        
        .strand-subject-content.collapsed {
            display: none;
        }
        
        /* TVL specific color */
        .strand-subject-header[data-strand="TVL-Cookery"] i:first-child {
            color: #1b5f06ff;
        }
        
        /* HUMMS specific color */
        .strand-subject-header[data-strand="HUMMS"] i:first-child {
            color: #37911cff;
        }
        
        /* GAS specific color */
        .strand-subject-header[data-strand="GAS"] i:first-child {
            color: #4fb131ff;
        }
        
        /* Subject table inside strand */
        .strand-table-wrapper {
            padding: 10px 15px;
        }
        
        .strand-subject-table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            border-radius: 12px;
            overflow: hidden;
        }
        
        .strand-subject-table th {
            background: #f8f9fa;
            padding: 12px 15px;
            text-align: left;
            font-weight: 600;
            color: #495057;
            border-bottom: 2px solid #e9ecef;
        }
        
        .strand-subject-table td {
            padding: 12px 15px;
            border-bottom: 1px solid #f1f3f5;
            vertical-align: middle;
        }
        
        .strand-subject-table tr:last-child td {
            border-bottom: none;
        }
        
        .strand-subject-table tr:hover {
            background: #f8f9fa;
        }
    </style>
</head>
<body>
    <!-- Mobile Menu Toggle -->
    <div class="menu-toggle" id="menuToggle">
        <i class="fas fa-bars"></i>
    </div>

    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <div class="logo">
                <div class="logo-icon">
                    <img src="../pictures/logo sa skwelahan.jpg" alt="School Logo" onerror="this.src='data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22%3E%3Ccircle cx=%2250%22 cy=%2250%22 r=%2245%22 fill=%22%230B4F2E%22 /%3E%3Ctext x=%2250%22 y=%2265%22 text-anchor=%22middle%22 fill=%22white%22 font-size=%2230%22 font-weight=%22bold%22%3EPLS%3C/text%3E%3C/svg%3E'">
                </div>
                <div class="logo-text">PLS<span>NHS</span></div>
            </div>
            <div class="school-badge">Placido L. Señor NHS</div>
        </div>

        <div class="admin-profile">
            <div class="admin-avatar">
                <?php if($profile_picture && file_exists("../" . $profile_picture)): ?>
                    <img src="../<?php echo $profile_picture; ?>" alt="Profile">
                <?php else: ?>
                    <div class="avatar-initial"><?php echo strtoupper(substr($admin_name, 0, 1)); ?></div>
                <?php endif; ?>
                <div class="online-dot"></div>
            </div>
            <div class="admin-name"><?php echo htmlspecialchars(explode(' ', $admin_name)[0]); ?></div>
            <div class="admin-role"><i class="fas fa-shield-alt"></i> Administrator</div>
        </div>

        <div class="nav-menu">
            <div class="nav-section">
                <div class="nav-section-title">MAIN MENU</div>
                <ul class="nav-items">
                    <li><a href="dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                    <li><a href="students.php"><i class="fas fa-user-graduate"></i> Students</a></li>
                    <li><a href="teachers.php"><i class="fas fa-chalkboard-user"></i> Teachers</a></li>
                    <li><a href="sections.php"><i class="fas fa-layer-group"></i> Sections</a></li>
                    <li><a href="subjects.php" class="active"><i class="fas fa-book"></i> Subjects</a></li>
                    <li><a href="enrollments.php"><i class="fas fa-file-signature"></i> Enrollments</a></li>
                </ul>
            </div>

            <div class="nav-section">
                <div class="nav-section-title">MANAGEMENT</div>
                <ul class="nav-items">
                    <li><a href="manage_accounts.php"><i class="fas fa-users-cog"></i> Accounts</a></li>
                    <li><a href="attendance.php"><i class="fas fa-calendar-check"></i> Attendance</a></li>
                </ul>
            </div>

            <div class="nav-section">
                <div class="nav-section-title">ACCOUNT</div>
                <ul class="nav-items">
                    <li><a href="profile.php"><i class="fas fa-user"></i> Profile</a></li>
                    <li><a href="../auth/logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
                </ul>
            </div>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main-content">
        <div class="page-header">
            <div>
                <h1>Subjects Management</h1>
                <p>Manage subjects offered per grade level | SHS subjects organized by strand (TVL, HUMMS, GAS)</p>
            </div>
        </div>

        <?php if($success_message): ?>
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo $success_message; ?></div>
        <?php endif; ?>

        <?php if($error_message): ?>
            <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?></div>
        <?php endif; ?>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-header"><h3>Total Subjects</h3><div class="stat-icon"><i class="fas fa-book"></i></div></div>
                <div class="stat-number"><?php echo $total_subjects; ?></div>
                <div class="stat-label">All subjects</div>
            </div>
            <div class="stat-card">
                <div class="stat-header"><h3>Junior High School</h3><div class="stat-icon"><i class="fas fa-users"></i></div></div>
                <div class="stat-number"><?php echo $jhs_count; ?></div>
                <div class="stat-label">Grades 7-10</div>
            </div>
            <div class="stat-card">
                <div class="stat-header"><h3>Senior High School</h3><div class="stat-icon"><i class="fas fa-user-graduate"></i></div></div>
                <div class="stat-number"><?php echo $shs_count; ?></div>
                <div class="stat-label">Grades 11-12</div>
            </div>
            <div class="stat-card">
                <div class="stat-header"><h3>Total Grades</h3><div class="stat-icon"><i class="fas fa-layer-group"></i></div></div>
                <div class="stat-number">6</div>
                <div class="stat-label">Grade levels</div>
            </div>
        </div>

        <!-- Grade Level Quick Navigation -->
        <div class="grade-cards">
            <?php foreach($grade_levels as $index => $grade): ?>
                <?php if($grade['id'] >= 1 && $grade['id'] <= 6): ?>
                <a href="?grade=<?php echo $grade['id']; ?>" class="grade-card <?php echo $grade_filter == $grade['id'] ? 'active' : ''; ?>">
                    <div class="grade-number"><?php echo $grade_display_names[$index]; ?></div>
                    <div class="grade-name"><?php echo htmlspecialchars($grade['grade_name']); ?></div>
                </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>

        <!-- Actions Bar with Strand Filter -->
        <div class="actions-bar">
            <form method="GET" action="" id="filterForm">
                <div class="filter-group">
                    <select name="grade" class="filter-select" id="gradeSelect">
                        <option value="">All Grades (7-12)</option>
                        <?php foreach($grade_levels as $grade): ?>
                            <?php if($grade['id'] >= 1 && $grade['id'] <= 6): ?>
                                <option value="<?php echo $grade['id']; ?>" <?php echo $grade_filter == $grade['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($grade['grade_name']); ?>
                                </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                    
                    <div class="strand-filter-group" id="strandFilterGroup" style="display: <?php echo ($grade_filter == 5 || $grade_filter == 6) ? 'inline-block' : 'none'; ?>;">
                        <select name="strand" class="filter-select" id="strandSelect">
                            <option value="">All Strands</option>
                            <?php foreach($strand_options as $strand): ?>
                                <option value="<?php echo $strand; ?>" <?php echo ($strand_filter == $strand) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($strand); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <button type="submit" class="btn-filter"><i class="fas fa-filter"></i> Apply</button>
                    <a href="subjects.php" class="btn-reset"><i class="fas fa-redo-alt"></i> Reset</a>
                </div>
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" name="search" id="searchInput" placeholder="Search subjects..." value="<?php echo htmlspecialchars($search_query); ?>">
                </div>
            </form>
            <button class="btn-add" onclick="openAddModal()"><i class="fas fa-plus-circle"></i> Add New Subject</button>
        </div>

        <!-- Subjects by Grade Level with Strand Grouping for SHS -->
        <?php if(count($subjects_by_grade_strand) > 0): ?>
            <?php for($grade_id = 1; $grade_id <= 6; $grade_id++): ?>
                <?php if(isset($subjects_by_grade_strand[$grade_id])): ?>
                    <?php $grade_data = $subjects_by_grade_strand[$grade_id]; ?>
                    <div class="grade-section">
                        <div class="grade-section-header" onclick="toggleGradeSection(this)">
                            <h2><i class="fas fa-layer-group"></i> <?php echo $grade_display_names[$grade_id-1]; ?> - <?php echo $grade_data['grade_name']; ?></h2>
                            <div style="display: flex; gap: 15px; align-items: center;">
                                <?php if($grade_id == 5 || $grade_id == 6): ?>
                                    <span class="badge"><?php echo count($grade_data['strands']); ?> Strands</span>
                                <?php else: ?>
                                    <span class="badge"><?php echo count($grade_data['subjects']); ?> Subjects</span>
                                <?php endif; ?>
                                <i class="fas fa-chevron-down toggle-icon"></i>
                            </div>
                        </div>
                        <div class="grade-section-content">
                            <?php if($grade_id == 5 || $grade_id == 6): ?>
                                <!-- SHS - Each strand has its own separate table -->
                                <?php foreach($strand_options as $strand_name): ?>
                                    <?php if(isset($grade_data['strands'][$strand_name]) && count($grade_data['strands'][$strand_name]) > 0): ?>
                                        <div class="strand-subject-section">
                                            <div class="strand-subject-header" data-strand="<?php echo $strand_name; ?>" onclick="toggleStrandSection(this)">
                                                <i class="fas fa-tag"></i>
                                                <h4><?php echo htmlspecialchars($strand_name); ?> Strand</h4>
                                                <span class="badge"><?php echo count($grade_data['strands'][$strand_name]); ?> Subjects</span>
                                                <i class="fas fa-chevron-down strand-subject-toggle"></i>
                                            </div>
                                            <div class="strand-subject-content">
                                                <div class="strand-table-wrapper">
                                                    <table class="strand-subject-table">
                                                        <thead>
                                                            <tr>
                                                                <th width="70%">Subject</th>
                                                                <th width="30%">Actions</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            <?php foreach($grade_data['strands'][$strand_name] as $subject): ?>
                                                                 <tr>
                                                                     <td>
                                                                        <div class="subject-info">
                                                                            <div class="subject-icon"><i class="fas fa-book-open"></i></div>
                                                                            <div class="subject-details">
                                                                                <h4><?php echo htmlspecialchars($subject['subject_name']); ?></h4>
                                                                                <?php if(!empty($subject['description'])): ?>
                                                                                    <span class="description-text"><?php echo htmlspecialchars(substr($subject['description'], 0, 50)); ?></span>
                                                                                <?php endif; ?>
                                                                            </div>
                                                                        </div>
                                                                    </td>
                                                                    <td>
                                                                        <div class="action-btns">
                                                                            <button onclick="viewSubject(<?php echo $subject['id']; ?>)" class="action-btn view" title="View">
                                                                                <i class="fas fa-eye"></i>
                                                                            </button>
                                                                            <button onclick="openEditModal(<?php echo $subject['id']; ?>)" class="action-btn edit" title="Edit">
                                                                                <i class="fas fa-edit"></i>
                                                                            </button>
                                                                            <a href="?delete=<?php echo $subject['id']; ?>" class="action-btn delete" onclick="return confirm('Delete this subject?')" title="Delete">
                                                                                <i class="fas fa-trash"></i>
                                                                            </a>
                                                                        </div>
                                                                    </td>
                                                                 </tr>
                                                            <?php endforeach; ?>
                                                        </tbody>
                                                     </table>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <!-- JHS - Single table for all subjects in the grade -->
                                <div class="strand-table-wrapper">
                                    <table class="strand-subject-table">
                                        <thead>
                                            <tr>
                                                <th width="70%">Subject</th>
                                                <th width="30%">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach($grade_data['subjects'] as $subject): ?>
                                                 <tr>
                                                     <td>
                                                        <div class="subject-info">
                                                            <div class="subject-icon"><i class="fas fa-book-open"></i></div>
                                                            <div class="subject-details">
                                                                <h4><?php echo htmlspecialchars($subject['subject_name']); ?></h4>
                                                                <?php if(!empty($subject['description'])): ?>
                                                                    <span class="description-text"><?php echo htmlspecialchars(substr($subject['description'], 0, 50)); ?></span>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div class="action-btns">
                                                            <button onclick="viewSubject(<?php echo $subject['id']; ?>)" class="action-btn view" title="View">
                                                                <i class="fas fa-eye"></i>
                                                            </button>
                                                            <button onclick="openEditModal(<?php echo $subject['id']; ?>)" class="action-btn edit" title="Edit">
                                                                <i class="fas fa-edit"></i>
                                                            </button>
                                                            <a href="?delete=<?php echo $subject['id']; ?>" class="action-btn delete" onclick="return confirm('Delete this subject?')" title="Delete">
                                                                <i class="fas fa-trash"></i>
                                                            </a>
                                                        </div>
                                                    </td>
                                                 </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endfor; ?>
        <?php else: ?>
            <div class="grade-section">
                <div class="no-data">
                    <i class="fas fa-book"></i>
                    <h3>No Subjects Found</h3>
                    <p>Click "Add New Subject" to get started.</p>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <!-- Add Subject Modal -->
    <div class="modal" id="addModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-plus-circle"></i> Add New Subject</h3>
                <button class="close-modal" onclick="closeAddModal()">&times;</button>
            </div>
            <form method="POST" action="" id="addSubjectForm">
                <div class="modal-body">
                    <div class="form-group">
                        <label>Subject Name *</label>
                        <input type="text" name="subject_name" id="add_subject_name" placeholder="e.g., Mathematics" required>
                    </div>
                    <div class="form-group">
                        <label>Grade Level *</label>
                        <select name="grade_id" id="add_grade_id" required>
                            <option value="">Select Grade Level</option>
                            <?php foreach($grade_levels as $grade): ?>
                                <?php if($grade['id'] >= 1 && $grade['id'] <= 6): ?>
                                    <option value="<?php echo $grade['id']; ?>"><?php echo htmlspecialchars($grade['grade_name']); ?></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <!-- Strand Field - Only shown for Grades 11-12 -->
                    <div class="form-group" id="add_strand_group" style="display: none;">
                        <label>Strand * (for Senior High School)</label>
                        <select name="strand" id="add_strand">
                            <option value="">Select Strand</option>
                            <option value="TVL-Cookery"> TVL - Cookery</option>
                            <option value="HUMMS"> HUMMS - Humanities and Social Sciences</option>
                            <option value="GAS"> GAS - General Academic Strand</option>
                        </select>
                        <div class="form-hint">
                            <i class="fas fa-info-circle"></i> Strand is required for Grade 11 and Grade 12 subjects
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Description (Optional)</label>
                        <textarea name="description" rows="3" placeholder="Brief description of the subject..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-cancel" onclick="closeAddModal()">Cancel</button>
                    <button type="submit" name="add_subject" class="btn-save">Add Subject</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Subject Modal -->
    <div class="modal" id="editModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-edit"></i> Edit Subject</h3>
                <button class="close-modal" onclick="closeEditModal()">&times;</button>
            </div>
            <form method="POST" action="" id="editSubjectForm">
                <input type="hidden" name="subject_id" id="edit_subject_id">
                <div class="modal-body">
                    <div class="form-group">
                        <label>Subject Name *</label>
                        <input type="text" name="subject_name" id="edit_subject_name" required>
                    </div>
                    <div class="form-group">
                        <label>Grade Level *</label>
                        <select name="grade_id" id="edit_grade_id" required>
                            <option value="">Select Grade Level</option>
                            <?php foreach($grade_levels as $grade): ?>
                                <?php if($grade['id'] >= 1 && $grade['id'] <= 6): ?>
                                    <option value="<?php echo $grade['id']; ?>"><?php echo htmlspecialchars($grade['grade_name']); ?></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <!-- Strand Field - Only shown for Grades 11-12 -->
                    <div class="form-group" id="edit_strand_group" style="display: none;">
                        <label>Strand * (for Senior High School)</label>
                        <select name="strand" id="edit_strand">
                            <option value="">Select Strand</option>
                            <option value="TVL-Cookery"> TVL - Cookery</option>
                            <option value="HUMMS"> HUMMS - Humanities and Social Sciences</option>
                            <option value="GAS"> GAS - General Academic Strand</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>Description</label>
                        <textarea name="description" id="edit_description" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-cancel" onclick="closeEditModal()">Cancel</button>
                    <button type="submit" name="edit_subject" class="btn-save">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <!-- View Subject Modal -->
    <div class="modal" id="viewModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-info-circle"></i> Subject Details</h3>
                <button class="close-modal" onclick="closeViewModal()">&times;</button>
            </div>
            <div class="modal-body" id="viewContent"></div>
            <div class="modal-footer">
                <button type="button" class="btn-cancel" onclick="closeViewModal()">Close</button>
            </div>
        </div>
    </div>

    <!-- JavaScript -->
    <script>
        const subjectData = {
            subjects: <?php echo json_encode($subjects); ?>,
            gradeLevels: <?php 
                $gradeMap = [];
                foreach($grade_levels as $g) {
                    $gradeMap[$g['id']] = $g['grade_name'];
                }
                echo json_encode($gradeMap);
            ?>
        };
        
        // Modal functions
        function openAddModal() {
            document.getElementById('addModal').style.display = 'flex';
            const form = document.getElementById('addSubjectForm');
            if (form) form.reset();
            const strandGroup = document.getElementById('add_strand_group');
            if (strandGroup) strandGroup.style.display = 'none';
        }
        
        function closeAddModal() {
            document.getElementById('addModal').style.display = 'none';
        }
        
        function openEditModal(id) {
            const subject = subjectData.subjects.find(s => s.id == id);
            if (subject) {
                document.getElementById('edit_subject_id').value = subject.id;
                document.getElementById('edit_subject_name').value = subject.subject_name;
                document.getElementById('edit_grade_id').value = subject.grade_id;
                document.getElementById('edit_description').value = subject.description || '';
                
                const strandSelect = document.getElementById('edit_strand');
                const strandGroup = document.getElementById('edit_strand_group');
                
                if (subject.strand && strandSelect) {
                    strandSelect.value = subject.strand;
                } else if (strandSelect) {
                    strandSelect.value = '';
                }
                
                const gradeId = parseInt(subject.grade_id);
                if (strandGroup) {
                    if (gradeId === 5 || gradeId === 6) {
                        strandGroup.style.display = 'block';
                        if (strandSelect) strandSelect.required = true;
                    } else {
                        strandGroup.style.display = 'none';
                        if (strandSelect) strandSelect.required = false;
                    }
                }
                
                document.getElementById('editModal').style.display = 'flex';
            }
        }
        
        function closeEditModal() {
            document.getElementById('editModal').style.display = 'none';
        }
        
        function viewSubject(id) {
            const subject = subjectData.subjects.find(s => s.id == id);
            if (subject) {
                const gradeName = subjectData.gradeLevels[subject.grade_id] || 'Unknown';
                let strandHtml = '';
                if (subject.strand) {
                    strandHtml = `
                        <div class="form-group">
                            <label>Strand</label>
                            <p style="background: #f8f9fa; padding: 10px; border-radius: 8px;">
                                <i class="fas fa-tag"></i> ${escapeHtml(subject.strand)}
                            </p>
                        </div>
                    `;
                }
                
                document.getElementById('viewContent').innerHTML = `
                    <div class="form-group">
                        <label>Subject Name</label>
                        <p style="background: #f8f9fa; padding: 10px; border-radius: 8px;">${escapeHtml(subject.subject_name)}</p>
                    </div>
                    <div class="form-group">
                        <label>Grade Level</label>
                        <p style="background: #f8f9fa; padding: 10px; border-radius: 8px;">${escapeHtml(gradeName)}</p>
                    </div>
                    ${strandHtml}
                    <div class="form-group">
                        <label>Description</label>
                        <p style="background: #f8f9fa; padding: 10px; border-radius: 8px;">${escapeHtml(subject.description) || 'No description provided.'}</p>
                    </div>
                `;
                document.getElementById('viewModal').style.display = 'flex';
            }
        }
        
        function closeViewModal() {
            document.getElementById('viewModal').style.display = 'none';
        }
        
        function escapeHtml(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
        
        function toggleGradeSection(element) {
            const gradeSection = element.closest('.grade-section');
            const content = gradeSection.querySelector('.grade-section-content');
            const icon = element.querySelector('.toggle-icon');
            
            if (content.classList.contains('collapsed')) {
                content.classList.remove('collapsed');
                if (icon) icon.classList.remove('rotated');
            } else {
                content.classList.add('collapsed');
                if (icon) icon.classList.add('rotated');
            }
        }
        
        function toggleStrandSection(element) {
            const strandSection = element.closest('.strand-subject-section');
            const content = strandSection.querySelector('.strand-subject-content');
            const icon = element.querySelector('.strand-subject-toggle');
            
            if (content.classList.contains('collapsed')) {
                content.classList.remove('collapsed');
                if (icon) icon.classList.remove('rotated');
            } else {
                content.classList.add('collapsed');
                if (icon) icon.classList.add('rotated');
            }
        }
        
        function toggleAddStrandField() {
            const gradeSelect = document.getElementById('add_grade_id');
            const strandGroup = document.getElementById('add_strand_group');
            const strandSelect = document.getElementById('add_strand');
            
            if (gradeSelect && strandGroup) {
                const gradeId = parseInt(gradeSelect.value);
                if (gradeId === 5 || gradeId === 6) {
                    strandGroup.style.display = 'block';
                    if (strandSelect) strandSelect.required = true;
                } else {
                    strandGroup.style.display = 'none';
                    if (strandSelect) {
                        strandSelect.required = false;
                        strandSelect.value = '';
                    }
                }
            }
        }
        
        function toggleEditStrandField() {
            const gradeSelect = document.getElementById('edit_grade_id');
            const strandGroup = document.getElementById('edit_strand_group');
            const strandSelect = document.getElementById('edit_strand');
            
            if (gradeSelect && strandGroup) {
                const gradeId = parseInt(gradeSelect.value);
                if (gradeId === 5 || gradeId === 6) {
                    strandGroup.style.display = 'block';
                    if (strandSelect) strandSelect.required = true;
                } else {
                    strandGroup.style.display = 'none';
                    if (strandSelect) {
                        strandSelect.required = false;
                        strandSelect.value = '';
                    }
                }
            }
        }
        
        // Form validation
        document.getElementById('addSubjectForm')?.addEventListener('submit', function(e) {
            const gradeId = document.getElementById('add_grade_id')?.value;
            const strand = document.getElementById('add_strand')?.value;
            
            if (gradeId == 5 || gradeId == 6) {
                if (!strand) {
                    e.preventDefault();
                    alert('Strand is required for Senior High School subjects (Grades 11-12). Please select TVL-Cookery, HUMMS, or GAS.');
                    return false;
                }
            }
            return true;
        });
        
        document.getElementById('editSubjectForm')?.addEventListener('submit', function(e) {
            const gradeId = document.getElementById('edit_grade_id')?.value;
            const strand = document.getElementById('edit_strand')?.value;
            
            if (gradeId == 5 || gradeId == 6) {
                if (!strand) {
                    e.preventDefault();
                    alert('Strand is required for Senior High School subjects (Grades 11-12). Please select TVL-Cookery, HUMMS, or GAS.');
                    return false;
                }
            }
            return true;
        });
        
        // DOM Event Listeners
        document.addEventListener('DOMContentLoaded', function() {
            // Auto-hide alerts
            setTimeout(() => {
                document.querySelectorAll('.alert').forEach(alert => {
                    alert.style.opacity = '0';
                    alert.style.transition = 'opacity 0.3s';
                    setTimeout(() => {
                        if (alert.parentNode) alert.remove();
                    }, 300);
                });
            }, 5000);
            
            // Add event listeners for strand toggles
            const addGradeSelect = document.getElementById('add_grade_id');
            if (addGradeSelect) addGradeSelect.addEventListener('change', toggleAddStrandField);
            
            const editGradeSelect = document.getElementById('edit_grade_id');
            if (editGradeSelect) editGradeSelect.addEventListener('change', toggleEditStrandField);
            
            // Grade filter auto-submit
            const gradeSelect = document.getElementById('gradeSelect');
            const strandFilterGroup = document.getElementById('strandFilterGroup');
            
            if (gradeSelect) {
                gradeSelect.addEventListener('change', function() {
                    const gradeId = parseInt(this.value);
                    if (gradeId === 5 || gradeId === 6) {
                        if (strandFilterGroup) strandFilterGroup.style.display = 'inline-block';
                    } else {
                        if (strandFilterGroup) strandFilterGroup.style.display = 'none';
                        const strandSelect = document.getElementById('strandSelect');
                        if (strandSelect) strandSelect.value = '';
                    }
                    document.getElementById('filterForm').submit();
                });
            }
            
            // Search debounce
            const searchInput = document.getElementById('searchInput');
            if (searchInput) {
                let typingTimer;
                searchInput.addEventListener('keyup', function() {
                    clearTimeout(typingTimer);
                    typingTimer = setTimeout(() => {
                        document.getElementById('filterForm').submit();
                    }, 500);
                });
            }
            
            // Mobile menu toggle
            const menuToggle = document.getElementById('menuToggle');
            const sidebar = document.getElementById('sidebar');
            if (menuToggle && sidebar) {
                menuToggle.addEventListener('click', () => {
                    sidebar.classList.toggle('active');
                });
            }
            
            // Close modals when clicking outside
            window.onclick = function(event) {
                const addModal = document.getElementById('addModal');
                const editModal = document.getElementById('editModal');
                const viewModal = document.getElementById('viewModal');
                
                if (event.target === addModal) addModal.style.display = 'none';
                if (event.target === editModal) editModal.style.display = 'none';
                if (event.target === viewModal) viewModal.style.display = 'none';
            }
            
            // Initialize all grade sections as expanded
            document.querySelectorAll('.grade-section-content').forEach(content => {
                content.classList.remove('collapsed');
            });
            document.querySelectorAll('.toggle-icon').forEach(icon => {
                icon.classList.remove('rotated');
            });
            
            // Initialize strand sections as expanded
            document.querySelectorAll('.strand-subject-content').forEach(content => {
                content.classList.remove('collapsed');
            });
            document.querySelectorAll('.strand-subject-toggle').forEach(icon => {
                icon.classList.remove('rotated');
            });
        });
    </script>
</body>
</html>