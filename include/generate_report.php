<?php
/**
 * Report Generator - Supports mPDF and PhpSpreadsheet
 * Location: /Applications/XAMPP/xamppfiles/htdocs/public_html/include/generate_report.php
 */

session_start();
include __DIR__ . '/../dbconnection/mainDb.php';

// Must be logged in and verified
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

// Check verification
$verified = false;
if (isset($_SESSION['nfc_verified_at']) && (time() - $_SESSION['nfc_verified_at'] <= 300)) {
    $verified = true;
} elseif (isset($_SESSION['password_verified_at']) && (time() - $_SESSION['password_verified_at'] <= 300)) {
    $verified = true;
}

if (!$verified) {
    header("Location: view_scraped.php");
    exit;
}

// Check if we have report data
if (!isset($_SESSION['report_data']) || !isset($_SESSION['report_format'])) {
    header("Location: view_scraped.php");
    exit;
}

$reportData = $_SESSION['report_data'];
$format = $_SESSION['report_format'];
$password = $_SESSION['report_password'] ?? '';

// Clear session data
unset($_SESSION['report_data'], $_SESSION['report_format'], $_SESSION['report_password']);

// Set time limit for report generation
set_time_limit(300);
ini_set('memory_limit', '1024M');

// Try multiple temp directory locations
$tempDirs = [
    sys_get_temp_dir() . '/mpdf_' . uniqid(),
    __DIR__ . '/../temp/mpdf',
    __DIR__ . '/../../temp/mpdf',
    '/tmp/mpdf_' . uniqid()
];

$tempDir = null;
foreach ($tempDirs as $dir) {
    if (!is_dir($dir)) {
        if (@mkdir($dir, 0777, true)) {
            $tempDir = $dir;
            break;
        }
    } else if (is_writable($dir)) {
        $tempDir = $dir;
        break;
    }
}

// If no temp directory works, use system temp
if (!$tempDir) {
    $tempDir = sys_get_temp_dir() . '/mpdf_' . uniqid();
    @mkdir($tempDir, 0777, true);
}

// Load required libraries
require_once __DIR__ . '/../vendor/autoload.php';

use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Color;

/**
 * Format bytes to human readable format
 */
function formatBytes($bytes, $precision = 2) {
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= pow(1024, $pow);
    return round($bytes, $precision) . ' ' . $units[$pow];
}

/**
 * Get health score class
 */
function getHealthScoreClass($score) {
    if ($score >= 80) return 'excellent';
    if ($score >= 60) return 'good';
    if ($score >= 40) return 'fair';
    return 'poor';
}

/**
 * Get health score color
 */
function getHealthScoreColor($score) {
    if ($score >= 80) return '#10b981';
    if ($score >= 60) return '#3b82f6';
    if ($score >= 40) return '#f59e0b';
    return '#ef4444';
}

/**
 * Generate PDF Report
 */
if ($format === 'pdf') {
    try {
        // Configure mPDF
        $config = [
            'mode' => 'utf-8',
            'format' => 'A4-L', // Landscape for better table display
            'margin_left' => 15,
            'margin_right' => 15,
            'margin_top' => 16,
            'margin_bottom' => 16,
            'tempDir' => $tempDir,
            'default_font_size' => 10,
            'default_font' => 'sans-serif'
        ];

        $mpdf = new Mpdf($config);

        // Set password if provided
        if (!empty($password)) {
            $mpdf->SetProtection(['copy', 'print'], $password, $password);
        }

        // Calculate statistics for the report
        $issueTypes = [
            'Security' => 0,
            'Performance' => 0,
            'Database' => 0,
            'Error Handling' => 0,
            'Code Quality' => 0
        ];
        
        foreach ($reportData['files'] as $file) {
            $issueTypes['Security'] += count($file['security_issues']);
            $issueTypes['Performance'] += count($file['performance_issues']);
            $issueTypes['Database'] += count($file['database_issues']);
            $issueTypes['Error Handling'] += count($file['error_issues']);
            $issueTypes['Code Quality'] += count($file['code_quality_issues']);
        }

        $healthColor = getHealthScoreColor($reportData['stats']['healthScore']);

        // Build HTML content
        $html = '
        <?php include __DIR__ . '/../include/theme-sync.php'; ?>
<!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <style>
                body { 
                    font-family: sans-serif, Arial, Helvetica; 
                    line-height: 1.5;
                    color: #333;
                    margin: 0;
                    padding: 20px;
                }
                h1 { 
                    color: #1e40af; 
                    border-bottom: 3px solid #3b82f6; 
                    padding-bottom: 10px;
                    font-size: 24px;
                    margin-top: 0;
                }
                h2 { 
                    color: #374151; 
                    margin-top: 25px;
                    border-bottom: 1px solid #e5e7eb;
                    padding-bottom: 5px;
                    font-size: 18px;
                }
                h3 {
                    color: #4b5563;
                    margin-top: 20px;
                    font-size: 16px;
                }
                table { 
                    width: 100%; 
                    border-collapse: collapse; 
                    margin: 15px 0;
                    font-size: 10px;
                }
                th { 
                    background: #f3f4f6; 
                    padding: 8px; 
                    text-align: left; 
                    border: 1px solid #d1d5db;
                    font-weight: bold;
                }
                td { 
                    padding: 6px 8px; 
                    border: 1px solid #d1d5db;
                }
                .critical { 
                    color: #dc2626; 
                    font-weight: bold;
                }
                .warning { 
                    color: #f59e0b; 
                    font-weight: bold;
                }
                .info { 
                    color: #3b82f6; 
                    font-weight: bold;
                }
                .success { 
                    color: #10b981; 
                    font-weight: bold;
                }
                .header { 
                    background: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%);
                    color: white; 
                    padding: 20px; 
                    margin-bottom: 20px;
                    border-radius: 8px;
                }
                .footer { 
                    margin-top: 30px; 
                    color: #6b7280; 
                    font-size: 8px; 
                    text-align: center;
                    border-top: 1px solid #e5e7eb;
                    padding-top: 15px;
                }
                .score-box { 
                    padding: 20px; 
                    border-radius: 10px; 
                    color: white; 
                    margin: 15px 0;
                    text-align: center;
                    background-color: ' . $healthColor . ';
                }
                .score-number {
                    font-size: 48px;
                    font-weight: bold;
                    line-height: 1.2;
                }
                .score-label {
                    font-size: 14px;
                    opacity: 0.9;
                }
                .badge {
                    display: inline-block;
                    padding: 2px 6px;
                    border-radius: 4px;
                    font-size: 8px;
                    font-weight: bold;
                }
                .badge-critical { background: #fee2e2; color: #dc2626; }
                .badge-warning { background: #fffbeb; color: #f59e0b; }
                .badge-success { background: #f0fdf4; color: #10b981; }
                .metric-grid {
                    display: grid;
                    grid-template-columns: repeat(3, 1fr);
                    gap: 10px;
                    margin: 15px 0;
                }
                .metric-item {
                    background: #f9fafb;
                    padding: 10px;
                    border-radius: 6px;
                    border-left: 4px solid #3b82f6;
                }
                .metric-label {
                    font-size: 9px;
                    color: #6b7280;
                }
                .metric-value {
                    font-size: 14px;
                    font-weight: bold;
                    color: #111827;
                }
                .page-break {
                    page-break-before: always;
                }
                .text-small { font-size: 9px; }
                .text-center { text-align: center; }
                .font-bold { font-weight: bold; }
                .mb-10 { margin-bottom: 10px; }
                .mt-20 { margin-top: 20px; }
            </style>
        </head>
        <body>
            <div class="header">
                <h1 style="color: white; margin: 0;">System Analytics Report</h1>
                <p style="margin: 5px 0 0; opacity: 0.9;">Generated: ' . date('F j, Y H:i:s') . '</p>
                <p style="margin: 0; opacity: 0.8;">Report ID: ' . uniqid('RPT_') . '</p>
            </div>
            
            <!-- Executive Summary -->
            <h2>Executive Summary</h2>
            <div class="score-box">
                <div class="score-number">' . $reportData['stats']['healthScore'] . '/100</div>
                <div class="score-label">System Health Score</div>
            </div>
            
            <div class="metric-grid">
                <div class="metric-item">
                    <div class="metric-label">Total Files Analyzed</div>
                    <div class="metric-value">' . number_format($reportData['stats']['fileCount']) . '</div>
                </div>
                <div class="metric-item">
                    <div class="metric-label">Total Code Size</div>
                    <div class="metric-value">' . $reportData['stats']['totalSizeFormatted'] . '</div>
                </div>
                <div class="metric-item">
                    <div class="metric-label">Critical Issues</div>
                    <div class="metric-value" style="color: #dc2626;">' . $reportData['stats']['criticalIssues'] . '</div>
                </div>
                <div class="metric-item">
                    <div class="metric-label">Warnings</div>
                    <div class="metric-value" style="color: #f59e0b;">' . $reportData['stats']['warningIssues'] . '</div>
                </div>
                <div class="metric-item">
                    <div class="metric-label">Info Items</div>
                    <div class="metric-value" style="color: #3b82f6;">' . $reportData['stats']['infoIssues'] . '</div>
                </div>
                <div class="metric-item">
                    <div class="metric-label">Total Issues</div>
                    <div class="metric-value">' . $reportData['stats']['totalIssues'] . '</div>
                </div>
            </div>
            
            <!-- System Health Summary -->
            <h2>System Health Summary</h2>
            <table>
                <tr>
                    <th width="30%">Metric</th>
                    <th width="40%">Value</th>
                    <th width="30%">Status</th>
                </tr>
                <tr>
                    <td>Total Files</td>
                    <td>' . number_format($reportData['stats']['fileCount']) . '</td>
                    <td><span class="badge badge-success">✓</span></td>
                </tr>
                <tr>
                    <td>Total Size</td>
                    <td>' . $reportData['stats']['totalSizeFormatted'] . '</td>
                    <td>' . ($reportData['stats']['totalSize'] > 104857600 ? '<span class="badge badge-warning">Large</span>' : '<span class="badge badge-success">Normal</span>') . '</td>
                </tr>
                <tr>
                    <td>Average File Size</td>
                    <td>' . $reportData['stats']['avgFileSizeFormatted'] . '</td>
                    <td>' . ($reportData['stats']['avgFileSize'] > 51200 ? '<span class="badge badge-warning">Large</span>' : '<span class="badge badge-success">Normal</span>') . '</td>
                </tr>
                <tr>
                    <td>Unique Functions</td>
                    <td>' . number_format($reportData['stats']['uniqueFunctions']) . '</td>
                    <td>-</td>
                </tr>
                <tr>
                    <td>Unique Classes</td>
                    <td>' . number_format($reportData['stats']['uniqueClasses']) . '</td>
                    <td>-</td>
                </tr>
                <tr>
                    <td>Unique Namespaces</td>
                    <td>' . number_format($reportData['stats']['uniqueNamespaces']) . '</td>
                    <td>-</td>
                </tr>
                <tr>
                    <td>Execution Time</td>
                    <td>' . $reportData['stats']['executionTime'] . 's</td>
                    <td>' . ($reportData['stats']['executionTime'] > 5 ? '<span class="badge badge-warning">Slow</span>' : '<span class="badge badge-success">Fast</span>') . '</td>
                </tr>
                <tr>
                    <td>Memory Usage</td>
                    <td>' . $reportData['stats']['memoryUsageFormatted'] . '</td>
                    <td>' . ($reportData['stats']['memoryUsage'] > 268435456 ? '<span class="badge badge-warning">High</span>' : '<span class="badge badge-success">Normal</span>') . '</td>
                </tr>
                <tr>
                    <td>Newest File</td>
                    <td>' . $reportData['stats']['newestFile'] . '</td>
                    <td>-</td>
                </tr>
                <tr>
                    <td>Oldest File</td>
                    <td>' . $reportData['stats']['oldestFile'] . '</td>
                    <td>-</td>
                </tr>
            </table>
            
            <h2>Issues Summary</h2>
            <table>
                <tr>
                    <th>Issue Type</th>
                    <th>Count</th>
                    <th>Percentage</th>
                </tr>
                <tr>
                    <td class="critical">Critical Issues</td>
                    <td>' . $reportData['stats']['criticalIssues'] . '</td>
                    <td>' . ($reportData['stats']['totalIssues'] > 0 ? round(($reportData['stats']['criticalIssues'] / $reportData['stats']['totalIssues']) * 100, 1) : 0) . '%</td>
                </tr>
                <tr>
                    <td class="warning">Warnings</td>
                    <td>' . $reportData['stats']['warningIssues'] . '</td>
                    <td>' . ($reportData['stats']['totalIssues'] > 0 ? round(($reportData['stats']['warningIssues'] / $reportData['stats']['totalIssues']) * 100, 1) : 0) . '%</td>
                </tr>
                <tr>
                    <td class="info">Info Items</td>
                    <td>' . $reportData['stats']['infoIssues'] . '</td>
                    <td>' . ($reportData['stats']['totalIssues'] > 0 ? round(($reportData['stats']['infoIssues'] / $reportData['stats']['totalIssues']) * 100, 1) : 0) . '%</td>
                </tr>
                <tr>
                    <td><strong>Total Issues</strong></td>
                    <td><strong>' . $reportData['stats']['totalIssues'] . '</strong></td>
                    <td>100%</td>
                </tr>
            </table>

            <h2>Issue Breakdown by Category</h2>
            <table>
                <tr>
                    <th>Category</th>
                    <th>Count</th>
                </tr>';
                
        foreach ($issueTypes as $category => $count) {
            $html .= '<tr>
                <td>' . $category . ' Issues</td>
                <td>' . $count . '</td>
            </tr>';
        }
        
        $html .= '</table>';

        // Critical Issues Section
        if (!empty($reportData['issues']['critical'])) {
            $html .= '<div class="page-break"></div>';
            $html .= '<h2 class="critical">⚠️ Critical Issues Requiring Immediate Attention</h2>';
            $html .= '<table>';
            $html .= '<tr><th width="40%">File</th><th width="60%">Issue</th></tr>';
            foreach ($reportData['issues']['critical'] as $issue) {
                $html .= '<tr>';
                $html .= '<td class="critical">' . htmlspecialchars(basename($issue['file'])) . '</td>';
                $html .= '<td class="critical">' . htmlspecialchars($issue['issue']) . '</td>';
                $html .= '</tr>';
            }
            $html .= '</table>';
        }

        // Warnings Section
        if (!empty($reportData['issues']['warning'])) {
            $html .= '<h2 class="warning">⚠️ Warnings - Should Be Addressed</h2>';
            $html .= '<table>';
            $html .= '<tr><th width="40%">File</th><th width="60%">Issue</th><th>Category</th></tr>';
            foreach ($reportData['issues']['warning'] as $issue) {
                $html .= '<tr>';
                $html .= '<td class="warning">' . htmlspecialchars(basename($issue['file'])) . '</td>';
                $html .= '<td class="warning">' . htmlspecialchars($issue['issue']) . '</td>';
                $html .= '<td>' . ($issue['category'] ?? 'General') . '</td>';
                $html .= '</tr>';
            }
            $html .= '</table>';
        }

        // Info Items Section
        if (!empty($reportData['issues']['info'])) {
            $html .= '<h2 class="info">ℹ️ Informational Items</h2>';
            $html .= '<table>';
            $html .= '<tr><th width="40%">File</th><th width="60%">Issue</th></tr>';
            foreach ($reportData['issues']['info'] as $issue) {
                $html .= '<tr>';
                $html .= '<td class="info">' . htmlspecialchars(basename($issue['file'])) . '</td>';
                $html .= '<td class="info">' . htmlspecialchars($issue['issue']) . '</td>';
                $html .= '</tr>';
            }
            $html .= '</table>';
        }

        // Top Problematic Files
        $html .= '<div class="page-break"></div>';
        $html .= '<h2>📊 Top Problematic Files</h2>';
        
        // Calculate issue counts per file
        $problemFiles = [];
        foreach ($reportData['files'] as $file) {
            $issueCount = count($file['security_issues']) + count($file['performance_issues']) + 
                         count($file['database_issues']) + count($file['error_issues']) +
                         count($file['code_quality_issues']);
            if ($issueCount > 0) {
                $problemFiles[] = [
                    'file' => $file['file_path'],
                    'name' => basename($file['file_path']),
                    'issues' => $issueCount,
                    'security' => count($file['security_issues']),
                    'performance' => count($file['performance_issues']),
                    'database' => count($file['database_issues']),
                    'error' => count($file['error_issues']),
                    'quality' => count($file['code_quality_issues'])
                ];
            }
        }
        
        // Sort by issue count
        usort($problemFiles, function($a, $b) {
            return $b['issues'] - $a['issues'];
        });
        
        // Take top 20
        $problemFiles = array_slice($problemFiles, 0, 20);
        
        if (!empty($problemFiles)) {
            $html .= '<table>';
            $html .= '<tr>
                        <th>File</th>
                        <th>Total</th>
                        <th>Sec</th>
                        <th>Perf</th>
                        <th>DB</th>
                        <th>Err</th>
                        <th>Qual</th>
                    </tr>';
            foreach ($problemFiles as $pf) {
                $html .= '<tr>';
                $html .= '<td>' . htmlspecialchars($pf['name']) . '</td>';
                $html .= '<td><strong>' . $pf['issues'] . '</strong></td>';
                $html .= '<td>' . ($pf['security'] > 0 ? '<span class="critical">' . $pf['security'] . '</span>' : $pf['security']) . '</td>';
                $html .= '<td>' . ($pf['performance'] > 0 ? '<span class="warning">' . $pf['performance'] . '</span>' : $pf['performance']) . '</td>';
                $html .= '<td>' . ($pf['database'] > 0 ? '<span class="warning">' . $pf['database'] . '</span>' : $pf['database']) . '</td>';
                $html .= '<td>' . ($pf['error'] > 0 ? '<span class="info">' . $pf['error'] . '</span>' : $pf['error']) . '</td>';
                $html .= '<td>' . ($pf['quality'] > 0 ? '<span class="info">' . $pf['quality'] . '</span>' : $pf['quality']) . '</td>';
                $html .= '</tr>';
            }
            $html .= '</table>';
        }

        // File Type Distribution
        $html .= '<h2>📁 File Type Distribution</h2>';
        $html .= '<table>';
        $html .= '<tr><th>Extension</th><th>Count</th><th>Percentage</th></tr>';
        foreach ($reportData['stats']['fileExtensions'] as $ext => $count) {
            $percentage = round(($count / $reportData['stats']['fileCount']) * 100, 1);
            $html .= '<tr>';
            $html .= '<td>.' . $ext . '</td>';
            $html .= '<td>' . $count . '</td>';
            $html .= '<td>' . $percentage . '%</td>';
            $html .= '</tr>';
        }
        $html .= '</table>';

        // Footer
        $html .= '
                <div class="footer">
                    <p>Generated by System Analytics Tool | Report ID: ' . uniqid() . '</p>
                    <p>This report contains confidential system information. Handle with care.</p>
                    ' . (!empty($password) ? '<p>🔒 This document is password protected.</p>' : '') . '
                </div>
            </div>
        </body>
        </html>';

        // Write HTML to PDF
        $mpdf->WriteHTML($html);
        
        // Output PDF
        $filename = 'System_Analytics_Report_' . date('Y-m-d_His') . '.pdf';
        $mpdf->Output($filename, Destination::DOWNLOAD);
        
    } catch (Exception $e) {
        // Fallback to HTML if PDF fails
        echo '<html><head><title>Report Generation Failed</title>';
        echo '<style>body{font-family:Arial;padding:20px;}</style></head><body>';
        echo '<h2>PDF Generation Failed - Displaying HTML Version</h2>';
        echo '<p>Error: ' . htmlspecialchars($e->getMessage()) . '</p>';
        echo '<hr>';
        echo $html;
        echo '</body></html>';
    }

} elseif ($format === 'excel') {
    // Generate Excel using PhpSpreadsheet
    try {
        $spreadsheet = new Spreadsheet();
        
        // Set document properties
        $spreadsheet->getProperties()
            ->setCreator($_SESSION['user_id'])
            ->setLastModifiedBy($_SESSION['user_id'])
            ->setTitle('System Analytics Report')
            ->setSubject('System Health Analysis')
            ->setDescription('Comprehensive system analysis report generated on ' . date('Y-m-d H:i:s'));
        
        // Remove default sheet
        $spreadsheet->removeSheetByIndex(0);
        
        // Create Summary Sheet
        $summarySheet = new \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet($spreadsheet, 'Summary');
        $spreadsheet->addSheet($summarySheet, 0);
        $sheet = $spreadsheet->setActiveSheetIndexByName('Summary');
        
        // Title
        $sheet->setCellValue('A1', 'System Analytics Report');
        $sheet->mergeCells('A1:D1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        
        $sheet->setCellValue('A2', 'Generated: ' . date('F j, Y H:i:s'));
        $sheet->mergeCells('A2:D2');
        $sheet->getStyle('A2')->getFont()->setItalic(true);
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        
        $sheet->setCellValue('A3', 'Report ID: ' . uniqid('RPT_'));
        $sheet->mergeCells('A3:D3');
        $sheet->getStyle('A3')->getFont()->setItalic(true);
        $sheet->getStyle('A3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        
        // Health Score
        $sheet->setCellValue('A5', 'System Health Score');
        $sheet->setCellValue('B5', $reportData['stats']['healthScore'] . '/100');
        $sheet->mergeCells('A5:B5');
        $sheet->getStyle('A5')->getFont()->setBold(true);
        $sheet->getStyle('B5')->getFont()->setBold(true)->setSize(14);
        
        // Stats Table
        $row = 7;
        $sheet->setCellValue('A' . $row, 'Metric');
        $sheet->setCellValue('B' . $row, 'Value');
        $sheet->setCellValue('C' . $row, 'Details');
        $sheet->getStyle('A' . $row . ':C' . $row)->getFont()->setBold(true);
        $sheet->getStyle('A' . $row . ':C' . $row)->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setRGB('F3F4F6');
        $row++;
        
        $stats = [
            'Total Files' => [number_format($reportData['stats']['fileCount']), 'Files scanned'],
            'Total Size' => [$reportData['stats']['totalSizeFormatted'], 'Combined size'],
            'Average File Size' => [$reportData['stats']['avgFileSizeFormatted'], 'Per file'],
            'Unique Functions' => [number_format($reportData['stats']['uniqueFunctions']), 'Function definitions'],
            'Unique Classes' => [number_format($reportData['stats']['uniqueClasses']), 'Class definitions'],
            'Unique Namespaces' => [number_format($reportData['stats']['uniqueNamespaces']), 'Namespaces used'],
            'Critical Issues' => [$reportData['stats']['criticalIssues'], 'Must fix immediately'],
            'Warnings' => [$reportData['stats']['warningIssues'], 'Should address'],
            'Info Items' => [$reportData['stats']['infoIssues'], 'Consider reviewing'],
            'Total Issues' => [$reportData['stats']['totalIssues'], 'All issues combined'],
            'Execution Time' => [$reportData['stats']['executionTime'] . 's', 'Scan duration'],
            'Memory Usage' => [$reportData['stats']['memoryUsageFormatted'], 'Peak memory'],
            'Newest File' => [$reportData['stats']['newestFile'], 'Last modified'],
            'Oldest File' => [$reportData['stats']['oldestFile'], 'First created']
        ];
        
        foreach ($stats as $key => $value) {
            $sheet->setCellValue('A' . $row, $key);
            $sheet->setCellValue('B' . $row, $value[0]);
            $sheet->setCellValue('C' . $row, $value[1]);
            
            // Color coding for issues
            if ($key === 'Critical Issues' && $value[0] > 0) {
                $sheet->getStyle('B' . $row)->getFont()->setBold(true)->getColor()->setRGB('DC2626');
            } elseif ($key === 'Warnings' && $value[0] > 0) {
                $sheet->getStyle('B' . $row)->getFont()->setBold(true)->getColor()->setRGB('F59E0B');
            }
            $row++;
        }
        
        // Issues Sheet
        $issuesSheet = new \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet($spreadsheet, 'Issues');
        $spreadsheet->addSheet($issuesSheet);
        $issuesSheet->setTitle('Issues');
        
        $row = 1;
        $issuesSheet->setCellValue('A' . $row, 'Severity');
        $issuesSheet->setCellValue('B' . $row, 'File');
        $issuesSheet->setCellValue('C' . $row, 'Issue');
        $issuesSheet->setCellValue('D' . $row, 'Category');
        $issuesSheet->setCellValue('E' . $row, 'File Path');
        
        $headerStyle = $issuesSheet->getStyle('A' . $row . ':E' . $row);
        $headerStyle->getFont()->setBold(true);
        $headerStyle->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setRGB('F3F4F6');
        $row++;
        
        // Critical Issues
        foreach ($reportData['issues']['critical'] as $issue) {
            $issuesSheet->setCellValue('A' . $row, 'CRITICAL');
            $issuesSheet->setCellValue('B' . $row, basename($issue['file']));
            $issuesSheet->setCellValue('C' . $row, $issue['issue']);
            $issuesSheet->setCellValue('D' . $row, $issue['category'] ?? 'Security');
            $issuesSheet->setCellValue('E' . $row, $issue['file']);
            $issuesSheet->getStyle('A' . $row)->getFont()->setBold(true)->getColor()->setRGB('DC2626');
            $row++;
        }
        
        // Warnings
        foreach ($reportData['issues']['warning'] as $issue) {
            $issuesSheet->setCellValue('A' . $row, 'WARNING');
            $issuesSheet->setCellValue('B' . $row, basename($issue['file']));
            $issuesSheet->setCellValue('C' . $row, $issue['issue']);
            $issuesSheet->setCellValue('D' . $row, $issue['category'] ?? 'Performance');
            $issuesSheet->setCellValue('E' . $row, $issue['file']);
            $issuesSheet->getStyle('A' . $row)->getFont()->setBold(true)->getColor()->setRGB('F59E0B');
            $row++;
        }
        
        // Info
        foreach ($reportData['issues']['info'] as $issue) {
            $issuesSheet->setCellValue('A' . $row, 'INFO');
            $issuesSheet->setCellValue('B' . $row, basename($issue['file']));
            $issuesSheet->setCellValue('C' . $row, $issue['issue']);
            $issuesSheet->setCellValue('D' . $row, $issue['category'] ?? 'General');
            $issuesSheet->setCellValue('E' . $row, $issue['file']);
            $issuesSheet->getStyle('A' . $row)->getFont()->setBold(true)->getColor()->setRGB('3B82F6');
            $row++;
        }
        
        // Files Sheet
        $filesSheet = new \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet($spreadsheet, 'Files');
        $spreadsheet->addSheet($filesSheet);
        $filesSheet->setTitle('Files');
        
        $row = 1;
        $filesSheet->setCellValue('A' . $row, 'File Name');
        $filesSheet->setCellValue('B' . $row, 'Path');
        $filesSheet->setCellValue('C' . $row, 'Extension');
        $filesSheet->setCellValue('D' . $row, 'Size');
        $filesSheet->setCellValue('E' . $row, 'Lines');
        $filesSheet->setCellValue('F' . $row, 'Functions');
        $filesSheet->setCellValue('G' . $row, 'Classes');
        $filesSheet->setCellValue('H' . $row, 'Issues');
        $filesSheet->setCellValue('I' . $row, 'Security Issues');
        $filesSheet->setCellValue('J' . $row, 'Last Modified');
        
        $headerStyle = $filesSheet->getStyle('A' . $row . ':J' . $row);
        $headerStyle->getFont()->setBold(true);
        $headerStyle->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setRGB('F3F4F6');
        $row++;
        
        foreach ($reportData['files'] as $file) {
            $totalIssues = count($file['security_issues']) + count($file['performance_issues']) + 
                          count($file['database_issues']) + count($file['error_issues']) +
                          count($file['code_quality_issues']);
            
            $filesSheet->setCellValue('A' . $row, $file['file_name']);
            $filesSheet->setCellValue('B' . $row, $file['file_path']);
            $filesSheet->setCellValue('C' . $row, $file['extension']);
            $filesSheet->setCellValue('D' . $row, $file['file_size_formatted']);
            $filesSheet->setCellValue('E' . $row, $file['line_count']);
            $filesSheet->setCellValue('F' . $row, count($file['functions']));
            $filesSheet->setCellValue('G' . $row, count($file['classes']));
            $filesSheet->setCellValue('H' . $row, $totalIssues);
            $filesSheet->setCellValue('I' . $row, count($file['security_issues']));
            $filesSheet->setCellValue('J' . $row, $file['last_modified']);
            
            // Color code based on issues
            if ($totalIssues > 0) {
                $color = $totalIssues > 10 ? 'FF0000' : ($totalIssues > 5 ? 'FFA500' : '0000FF');
                $filesSheet->getStyle('H' . $row)->getFont()->getColor()->setRGB($color);
            }
            if (count($file['security_issues']) > 0) {
                $filesSheet->getStyle('I' . $row)->getFont()->getColor()->setRGB('FF0000');
            }
            
            $row++;
        }
        
        // Statistics Sheet
        $statsSheet = new \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet($spreadsheet, 'Statistics');
        $spreadsheet->addSheet($statsSheet);
        $statsSheet->setTitle('Statistics');
        
        $row = 1;
        $statsSheet->setCellValue('A' . $row, 'File Type Distribution');
        $statsSheet->mergeCells('A' . $row . ':B' . $row);
        $statsSheet->getStyle('A' . $row)->getFont()->setBold(true);
        $row++;
        
        $statsSheet->setCellValue('A' . $row, 'Extension');
        $statsSheet->setCellValue('B' . $row, 'Count');
        $statsSheet->setCellValue('C' . $row, 'Percentage');
        $statsSheet->getStyle('A' . $row . ':C' . $row)->getFont()->setBold(true);
        $row++;
        
        foreach ($reportData['stats']['fileExtensions'] as $ext => $count) {
            $percentage = round(($count / $reportData['stats']['fileCount']) * 100, 1);
            $statsSheet->setCellValue('A' . $row, '.' . $ext);
            $statsSheet->setCellValue('B' . $row, $count);
            $statsSheet->setCellValue('C' . $row, $percentage . '%');
            $row++;
        }
        
        $row += 2;
        $statsSheet->setCellValue('A' . $row, 'Issue Categories');
        $statsSheet->mergeCells('A' . $row . ':B' . $row);
        $statsSheet->getStyle('A' . $row)->getFont()->setBold(true);
        $row++;
        
        $statsSheet->setCellValue('A' . $row, 'Category');
        $statsSheet->setCellValue('B' . $row, 'Count');
        $statsSheet->getStyle('A' . $row . ':B' . $row)->getFont()->setBold(true);
        $row++;
        
        foreach ($reportData['stats']['issueCategories'] as $category => $count) {
            $statsSheet->setCellValue('A' . $row, $category);
            $statsSheet->setCellValue('B' . $row, $count);
            $row++;
        }
        
        // Auto-size columns for all sheets
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            foreach (range('A', 'Z') as $col) {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }
        }
        
        // Set password if provided
        if (!empty($password)) {
            $spreadsheet->getSecurity()->setLockWindows(true);
            $spreadsheet->getSecurity()->setLockStructure(true);
            $spreadsheet->getSecurity()->setWorkbookPassword($password);
            
            // Protect each sheet
            for ($i = 0; $i < $spreadsheet->getSheetCount(); $i++) {
                $sheet = $spreadsheet->getSheet($i);
                $sheet->getProtection()->setSheet(true);
                $sheet->getProtection()->setPassword($password);
            }
        }
        
        // Generate file
        $writer = new Xlsx($spreadsheet);
        $filename = 'System_Analytics_Report_' . date('Y-m-d_His') . '.xlsx';
        
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: max-age=0');
        header('Expires: Mon, 26 Jul 1997 05:00:00 GMT');
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
        header('Cache-Control: cache, must-revalidate');
        header('Pragma: public');
        
        $writer->save('php://output');
        
    } catch (Exception $e) {
        die('Excel Generation Error: ' . $e->getMessage());
    }
    
} elseif ($format === 'csv') {
    // Generate CSV
    try {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        
        $row = 1;
        $sheet->setCellValue('A' . $row, 'System Analytics Report');
        $sheet->setCellValue('B' . $row, date('Y-m-d H:i:s'));
        $row += 2;
        
        // Stats
        $stats = [
            'Health Score' => $reportData['stats']['healthScore'] . '/100',
            'Total Files' => $reportData['stats']['fileCount'],
            'Total Size' => $reportData['stats']['totalSizeFormatted'],
            'Average File Size' => $reportData['stats']['avgFileSizeFormatted'],
            'Unique Functions' => $reportData['stats']['uniqueFunctions'],
            'Unique Classes' => $reportData['stats']['uniqueClasses'],
            'Critical Issues' => $reportData['stats']['criticalIssues'],
            'Warnings' => $reportData['stats']['warningIssues'],
            'Info Items' => $reportData['stats']['infoIssues'],
            'Total Issues' => $reportData['stats']['totalIssues'],
            'Execution Time' => $reportData['stats']['executionTime'] . 's',
            'Memory Usage' => $reportData['stats']['memoryUsageFormatted']
        ];
        
        foreach ($stats as $key => $value) {
            $sheet->setCellValue('A' . $row, $key);
            $sheet->setCellValue('B' . $row, $value);
            $row++;
        }
        
        $row += 2;
        $sheet->setCellValue('A' . $row, 'Issues List');
        $row++;
        $sheet->setCellValue('A' . $row, 'Severity');
        $sheet->setCellValue('B' . $row, 'File');
        $sheet->setCellValue('C' . $row, 'Issue');
        $sheet->setCellValue('D' . $row, 'Category');
        $row++;
        
        foreach ($reportData['issues']['critical'] as $issue) {
            $sheet->setCellValue('A' . $row, 'CRITICAL');
            $sheet->setCellValue('B' . $row, $issue['file']);
            $sheet->setCellValue('C' . $row, $issue['issue']);
            $sheet->setCellValue('D' . $row, $issue['category'] ?? 'Security');
            $row++;
        }
        
        foreach ($reportData['issues']['warning'] as $issue) {
            $sheet->setCellValue('A' . $row, 'WARNING');
            $sheet->setCellValue('B' . $row, $issue['file']);
            $sheet->setCellValue('C' . $row, $issue['issue']);
            $sheet->setCellValue('D' . $row, $issue['category'] ?? 'Performance');
            $row++;
        }
        
        foreach ($reportData['issues']['info'] as $issue) {
            $sheet->setCellValue('A' . $row, 'INFO');
            $sheet->setCellValue('B' . $row, $issue['file']);
            $sheet->setCellValue('C' . $row, $issue['issue']);
            $sheet->setCellValue('D' . $row, $issue['category'] ?? 'General');
            $row++;
        }
        
        // Files List
        $row += 2;
        $sheet->setCellValue('A' . $row, 'Files List');
        $row++;
        $sheet->setCellValue('A' . $row, 'File Name');
        $sheet->setCellValue('B' . $row, 'Path');
        $sheet->setCellValue('C' . $row, 'Size');
        $sheet->setCellValue('D' . $row, 'Issues');
        $sheet->setCellValue('E' . $row, 'Security Issues');
        $row++;
        
        foreach ($reportData['files'] as $file) {
            $totalIssues = count($file['security_issues']) + count($file['performance_issues']) + 
                          count($file['database_issues']) + count($file['error_issues']) +
                          count($file['code_quality_issues']);
            
            $sheet->setCellValue('A' . $row, $file['file_name']);
            $sheet->setCellValue('B' . $row, $file['file_path']);
            $sheet->setCellValue('C' . $row, $file['file_size_formatted']);
            $sheet->setCellValue('D' . $row, $totalIssues);
            $sheet->setCellValue('E' . $row, count($file['security_issues']));
            $row++;
        }
        
        // Auto-size columns
        foreach (range('A', 'E') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        
        $writer = new Csv($spreadsheet);
        $filename = 'System_Analytics_Report_' . date('Y-m-d_His') . '.csv';
        
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: max-age=0');
        
        $writer->save('php://output');
        
    } catch (Exception $e) {
        die('CSV Generation Error: ' . $e->getMessage());
    }
}

exit;
?>