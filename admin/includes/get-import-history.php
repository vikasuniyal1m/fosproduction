<?php
include 'db.php';
include 'admin-auth.php';

// Check if import_history table exists
$tableCheck = $conn->query("SHOW TABLES LIKE 'import_history'");
if ($tableCheck->num_rows > 0) {
    // Table exists, fetch import history
    $sql = "SELECT ih.*, au.name as imported_by_name 
            FROM import_history ih 
            LEFT JOIN admin_users au ON ih.imported_by = au.id 
            ORDER BY ih.created_at DESC 
            LIMIT 10";
    $result = $conn->query($sql);

    if ($result && $result->num_rows > 0) {
        while($row = $result->fetch_assoc()) {
            $status_badge = '';
            switch($row['status']) {
                case 'completed':
                    $status_badge = '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Completed</span>';
                    break;
                case 'failed':
                    $status_badge = '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Failed</span>';
                    break;
                default:
                    $status_badge = '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25">Pending</span>';
            }
            
            $file_name = htmlspecialchars($row['file_name']);
            $date = date('M j, Y g:i A', strtotime($row['created_at']));
            $success_count = $row['successful_records'];
            $failed_count = $row['failed_records'];
            $total_count = $row['total_records'];
            
            echo "<tr>
                    <td class='small'>{$date}</td>
                    <td class='small text-truncate' style='max-width: 150px;' title='{$file_name}'>{$file_name}</td>
                    <td>{$status_badge}</td>
                    <td class='small'>
                        <span class='text-success'>{$success_count}</span> / 
                        <span class='text-danger'>{$failed_count}</span> / 
                        <span class='text-muted'>{$total_count}</span>
                    </td>
                    <td>
                        <button class='btn btn-sm btn-outline-primary view-details' data-id='{$row['id']}'>
                            <iconify-icon icon='mdi:eye-outline' class='bi-icon-sm'></iconify-icon>
                        </button>
                    </td>
                  </tr>";
        }
    } else {
        echo '<tr>
                <td colspan="5" class="text-center text-muted py-4">
                    <iconify-icon icon="mdi:file-import-outline" class="bi-icon-xl text-muted mb-2"></iconify-icon>
                    <p class="mb-1 small fw-semibold">No import history found</p>
                    <small class="text-muted">Import history will appear here after your first upload</small>
                </td>
              </tr>';
    }
} else {
    // Table doesn't exist
    echo '<tr>
            <td colspan="5" class="text-center text-muted py-4">
                <iconify-icon icon="mdi:database-outline" class="bi-icon-xl text-muted mb-2"></iconify-icon>
                <p class="mb-1 small fw-semibold">Import history not set up</p>
                <small class="text-muted">The import history table needs to be created</small>
            </td>
          </tr>';
}
?>