<?php
require_once(__DIR__ . '/tcpdf/tcpdf.php');
session_start();

if (!isset($_SESSION['username']) || $_SESSION['role'] != 'professor') {
    header("Location: login.php");
    exit();
}

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "skooltech";

// Create DB connection
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

if (isset($_POST['download_pdf'])) {
    $student_id = $_POST['student_id'];

    // Fetch student report card data
    $sql = "SELECT s.name, s.student_number, ss.subject, ss.assignment_score, ss.quiz_score, ss.exam_score 
            FROM students s 
            JOIN subject_scores ss ON s.id = ss.student_id 
            WHERE s.id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $result = $stmt->get_result();

    // Initialize report card array
    $reportCard = [
        'name' => '',
        'student_number' => '',
        'subjects' => [],
        'gwa' => 0
    ];

    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            if (empty($reportCard['name'])) {
                $reportCard['name'] = $row['name'];
                $reportCard['student_number'] = $row['student_number'];
            }
            $reportCard['subjects'][$row['subject']][] = [
                'assignment_score' => $row['assignment_score'],
                'quiz_score' => $row['quiz_score'],
                'exam_score' => $row['exam_score']
            ];
        }
    }

    // Calculate GWA
    $totalScore = 0;
    $totalSubjects = 0;

    foreach ($reportCard['subjects'] as $subject => $scores) {
        $assignmentAvg = array_sum(array_column($scores, 'assignment_score')) / count($scores);
        $quizAvg = array_sum(array_column($scores, 'quiz_score')) / count($scores);
        $examAvg = array_sum(array_column($scores, 'exam_score')) / count($scores);
        $subjectAvg = ($assignmentAvg + $quizAvg + $examAvg) / 3;

        $totalScore += $subjectAvg;
        $totalSubjects++;
    }

    $reportCard['gwa'] = $totalSubjects > 0 ? round($totalScore / $totalSubjects, 2) : 0;

    // Generate PDF
    $pdf = new TCPDF('L', PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
    $pdf->AddPage();

    // Insert logo
    $imageFile = __DIR__ . '/images/logo.png'; // Change to your actual image path
    if (file_exists($imageFile)) {
        $pdf->Image($imageFile, 10, 10, 30, 30);
    }

    // Title and student details
    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->Cell(0, 10, 'Laguna College', 0, 1, 'C');

    $pdf->SetFont('helvetica', '', 14);
    $pdf->Cell(0, 10, $reportCard['name'] . "'s Report Card", 0, 1, 'C');
    $pdf->Cell(0, 10, 'Student Number: ' . $reportCard['student_number'], 0, 1, 'C');

    // Table header
    $pdf->Ln(5);
    $pdf->SetFont('helvetica', 'B', 12);
    $colWidths = [60, 60, 60, 60];
    $x = ($pdf->getPageWidth() - array_sum($colWidths)) / 2;
    $pdf->SetX($x);
    $pdf->Cell($colWidths[0], 10, 'Subject', 1, 0, 'C');
    $pdf->Cell($colWidths[1], 10, 'Assignment Score', 1, 0, 'C');
    $pdf->Cell($colWidths[2], 10, 'Quiz Score', 1, 0, 'C');
    $pdf->Cell($colWidths[3], 10, 'Exam Score', 1, 1, 'C');

    // Table body
    $pdf->SetFont('helvetica', '', 12);
    foreach ($reportCard['subjects'] as $subject => $scores) {
        $assignmentAvg = round(array_sum(array_column($scores, 'assignment_score')) / count($scores), 2);
        $quizAvg = round(array_sum(array_column($scores, 'quiz_score')) / count($scores), 2);
        $examAvg = round(array_sum(array_column($scores, 'exam_score')) / count($scores), 2);

        $pdf->SetX($x);
        $pdf->Cell($colWidths[0], 10, $subject, 1);
        $pdf->Cell($colWidths[1], 10, $assignmentAvg, 1);
        $pdf->Cell($colWidths[2], 10, $quizAvg, 1);
        $pdf->Cell($colWidths[3], 10, $examAvg, 1);
        $pdf->Ln();
    }

    // Add GWA and date
    $pdf->Ln(5);
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->Cell(0, 10, 'GWA: ' . $reportCard['gwa'], 0, 1, 'C');

    $pdf->SetFont('helvetica', 'I', 10);
    $pdf->Cell(0, 10, 'Date Issued: ' . date('Y-m-d'), 0, 0, 'C');

    // Output
    $pdf->Output('report_card_' . $student_id . '.pdf', 'D');
}
?>
