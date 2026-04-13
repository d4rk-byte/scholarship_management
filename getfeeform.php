<?php
include("php/dbconnect.php");
include("php/checklogin.php");

db_add_column_if_missing($conn, 'fees_transaction', 'record_type', "VARCHAR(20) NOT NULL DEFAULT 'billing'");
db_add_column_if_missing($conn, 'fees_transaction', 'program', "VARCHAR(150) NOT NULL DEFAULT ''");
db_add_column_if_missing($conn, 'fees_transaction', 'semester', "VARCHAR(60) NOT NULL DEFAULT ''");
db_add_column_if_missing($conn, 'fees_transaction', 'academic_year', "VARCHAR(30) NOT NULL DEFAULT ''");
db_add_column_if_missing($conn, 'fees_transaction', 'batch_label', "VARCHAR(60) NOT NULL DEFAULT ''");
db_add_column_if_missing($conn, 'fees_transaction', 'region', "VARCHAR(100) NOT NULL DEFAULT ''");
db_add_column_if_missing($conn, 'fees_transaction', 'billing_batch_id', "INT(11) DEFAULT NULL");
db_add_column_if_missing($conn, 'fees_transaction', 'signed_billing_doc', "VARCHAR(255) NOT NULL DEFAULT ''");

function ensure_billing_batch_schema_for_getfeeform($conn)
{
  $sql = "CREATE TABLE IF NOT EXISTS billing_batch (
      id INT(11) NOT NULL AUTO_INCREMENT,
      program VARCHAR(150) NOT NULL,
      academic_year VARCHAR(30) NOT NULL,
      semester VARCHAR(60) NOT NULL,
      batch_label VARCHAR(60) NOT NULL DEFAULT '',
      region VARCHAR(100) NOT NULL DEFAULT '',
      billing_date DATE NOT NULL,
      billing_total_amount DECIMAL(12,2) NOT NULL,
      scholar_count INT(11) NOT NULL DEFAULT 0,
      signed_billing_doc VARCHAR(255) NOT NULL DEFAULT '',
  program_batch_ref VARCHAR(80) DEFAULT NULL,
      status VARCHAR(20) NOT NULL DEFAULT 'open',
      delete_status ENUM('0','1') NOT NULL DEFAULT '0',
      created_by INT(11) DEFAULT NULL,
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

  $conn->query($sql);
  db_add_column_if_missing($conn, 'billing_batch', 'batch_label', "VARCHAR(60) NOT NULL DEFAULT ''");
  db_add_column_if_missing($conn, 'billing_batch', 'region', "VARCHAR(100) NOT NULL DEFAULT ''");
  db_add_column_if_missing($conn, 'billing_batch', 'status', "VARCHAR(20) NOT NULL DEFAULT 'open'");
  db_add_column_if_missing($conn, 'billing_batch', 'scholar_count', "INT(11) NOT NULL DEFAULT 0");
  db_add_column_if_missing($conn, 'billing_batch', 'signed_billing_doc', "VARCHAR(255) NOT NULL DEFAULT ''");
  db_add_column_if_missing($conn, 'billing_batch', 'delete_status', "ENUM('0','1') NOT NULL DEFAULT '0'");
  db_add_column_if_missing($conn, 'billing_batch', 'program_batch_ref', "VARCHAR(80) DEFAULT NULL");
  db_add_index_if_missing($conn, 'billing_batch', 'uk_program_batch_ref', "ADD UNIQUE KEY uk_program_batch_ref (program_batch_ref)");
  ensure_billing_program_batch_refs($conn);
}

ensure_billing_batch_schema_for_getfeeform($conn);

if(isset($_POST['req']) && $_POST['req']=='1') 
{

$sid = (isset($_POST['student']) && ctype_digit((string)$_POST['student'])) ? intval($_POST['student']) : 0;

$stmtStudent = $conn->prepare("SELECT s.id,s.sname,s.balance,s.fees,s.contact,COALESCE(NULLIF(b.year_level, ''), b.grade) AS year_level,s.joindate,s.scholarship_program,s.scholarship_semester,s.scholarship_academic_year FROM student AS s, grade AS b WHERE (b.id=CAST(COALESCE(NULLIF(s.year_level, ''), s.grade) AS UNSIGNED) OR TRIM(COALESCE(NULLIF(s.year_level, ''), s.grade))=TRIM(COALESCE(NULLIF(b.year_level, ''), b.grade))) AND s.delete_status='0' AND s.id=?");
$stmtStudent->bind_param("i", $sid);
$stmtStudent->execute();
$q = $stmtStudent->get_result();
if($q->num_rows>0)
{

$res = $q->fetch_assoc();
$safeSname = e($res['sname']);
$safeContact = e($res['contact']);
$safeFees = e($res['fees']);
$safeBalance = e($res['balance']);
$safeId = e($res['id']);
$safeScholarshipProgram = e($res['scholarship_program']);
$scholarshipAcademicYear = isset($res['scholarship_academic_year']) ? $res['scholarship_academic_year'] : '';
if ($scholarshipAcademicYear === '') {
  $scholarshipAcademicYear = get_default_academic_year($conn);
}
$safeScholarshipAcademicYear = e($scholarshipAcademicYear);
$safeScholarshipSemester = e($res['scholarship_semester']);
$academicYearOptions = get_academic_year_options($conn);
if ($scholarshipAcademicYear !== '' && !in_array($scholarshipAcademicYear, $academicYearOptions, true)) {
  array_unshift($academicYearOptions, $scholarshipAcademicYear);
}
$semesterOptions = get_semester_options();
if ($res['scholarship_semester'] !== '' && !in_array($res['scholarship_semester'], $semesterOptions, true)) {
  array_unshift($semesterOptions, $res['scholarship_semester']);
}
$programOptions = get_program_options($conn);
if ($res['scholarship_program'] !== '' && !in_array($res['scholarship_program'], $programOptions, true)) {
  array_unshift($programOptions, $res['scholarship_program']);
}
$academicYearOptionsHtml = '';
foreach ($academicYearOptions as $optYear) {
  $safeOptYear = e($optYear);
  $selected = ($optYear === $scholarshipAcademicYear) ? ' selected="selected"' : '';
  $academicYearOptionsHtml .= '<option value="' . $safeOptYear . '"' . $selected . '>' . $safeOptYear . '</option>';
}
$semesterOptionsHtml = '';
foreach ($semesterOptions as $optSemester) {
  $safeOptSemester = e($optSemester);
  $selected = ($optSemester === $res['scholarship_semester']) ? ' selected="selected"' : '';
  $semesterOptionsHtml .= '<option value="' . $safeOptSemester . '"' . $selected . '>' . $safeOptSemester . '</option>';
}
$programOptionsHtml = '';
foreach ($programOptions as $optProgram) {
  $safeOptProgram = e($optProgram);
  $selected = ($optProgram === $res['scholarship_program']) ? ' selected="selected"' : '';
  $programOptionsHtml .= '<option value="' . $safeOptProgram . '"' . $selected . '>' . $safeOptProgram . '</option>';
}
$csrf = e(csrf_token());
echo '  <form class="form-horizontal" id ="signupForm1" action="fees.php" method="post">
  <div class="form-group">
    <label class="control-label col-sm-2" for="email">Name:</label>
    <div class="col-sm-10">
      <input type="text" class="form-control" disabled  value="'.$safeSname.'" />
    </div>
  </div>
  
  <div class="form-group">
    <label class="control-label col-sm-2" for="email">Contact:</label>
    <div class="col-sm-10">
      <input type="text" class="form-control" disabled  value="'.$safeContact.'" />
    </div>
  </div>
  
  
  <div class="form-group">
    <label class="control-label col-sm-2" for="email">Total Fee:</label>
    <div class="col-sm-10">
      <input type="text" class="form-control" name="totalfee" id="totalfee"   value="'.$safeFees.'" disabled />
    </div>
  </div>
  
  
  <div class="form-group">
    <label class="control-label col-sm-2" for="email">Balance:</label>
    <div class="col-sm-10">
      <input type="text" class="form-control" name="balance"  id="balance" value="'.$safeBalance.'" disabled />
    <input type="hidden" value="'.$safeId.'" name="sid">
    <input type="hidden" name="csrf_token" value="'.$csrf.'">
    </div>
  </div>
  
  
  <div class="form-group">
    <label class="control-label col-sm-2" for="email">Paid:</label>
    <div class="col-sm-10">
      <input type="text" class="form-control" name="paid"  id="paid"  />
    </div>
  </div>
  
  <div class="form-group">
    <label class="control-label col-sm-2" for="email">Date:</label>
    <div class="col-sm-10">
	
      <input type="text" class="form-control" name="submitdate"  id="submitdate" style="background:#fff;"  readonly />
    </div>
  </div>

  <div class="form-group">
    <label class="control-label col-sm-2" for="email">Scholarship Program:</label>
    <div class="col-sm-10">
      <select class="form-control" name="scholarship_program" id="scholarship_program">
        <option value="">Select Program</option>
        '.$programOptionsHtml.'
      </select>
      <a href="program.php?action=add" class="btn btn-link btn-xs" style="padding-left:0;">Add Program</a>
    </div>
  </div>

  <div class="form-group">
    <label class="control-label col-sm-2" for="email">Academic Year:</label>
    <div class="col-sm-10">
      <select class="form-control" name="scholarship_academic_year" id="scholarship_academic_year">
        <option value="">Select Academic Year</option>
        '.$academicYearOptionsHtml.'
      </select>
      <a href="academic_year.php?action=add" class="btn btn-link btn-xs" style="padding-left:0;">Add Academic Year</a>
    </div>
  </div>

  <div class="form-group">
    <label class="control-label col-sm-2" for="email">Scholarship Semester:</label>
    <div class="col-sm-10">
      <select class="form-control" name="scholarship_semester" id="scholarship_semester">
        <option value="">Select Semester</option>
        '.$semesterOptionsHtml.'
      </select>
    </div>
  </div>

  <div class="form-group">
    <label class="control-label col-sm-2" for="email">Sync:</label>
    <div class="col-sm-10">
      <label style="font-weight:normal; margin-top:6px;">
        <input type="checkbox" name="sync_to_disbursed" id="sync_to_disbursed" value="1" /> Also create disbursed record
      </label>
    </div>
  </div>

  <div id="sync_disbursed_fields" style="display:none;">
    <div class="form-group">
      <label class="control-label col-sm-2" for="email">ADA No.:</label>
      <div class="col-sm-10">
        <input type="text" class="form-control" name="ada_no" id="ada_no" />
      </div>
    </div>

    <div class="form-group">
      <label class="control-label col-sm-2" for="email">OR No.:</label>
      <div class="col-sm-10">
        <input type="text" class="form-control" name="or_no" id="or_no" />
      </div>
    </div>

    <div class="form-group">
      <label class="control-label col-sm-2" for="email">OR Date:</label>
      <div class="col-sm-10">
        <input type="text" class="form-control" name="or_date" id="or_date" style="background:#fff;" readonly />
      </div>
    </div>
  </div>
  
  
   <div class="form-group">
    <label class="control-label col-sm-2" for="email">Remark:</label>
    <div class="col-sm-10">
      <textarea class="form-control" name="transcation_remark" id="transcation_remark"></textarea>
    </div>
  </div>
 
 
 
 
 
  <div class="form-group"> 
    <div class="col-sm-offset-2 col-sm-10">
      <button type="submit" class="btn btn-info" style="border-radius:0%" name="save">Submit</button>
    </div>
  </div>
</form>

<script type="text/javascript">
$(document).ready( function() {
$("#submitdate").datepicker( {
        changeMonth: true,
        changeYear: true,
       
        dateFormat: "yy-mm-dd",
      
    });
	
	
///////////////////////////

  function toggleSyncFields() {
    if ($("#sync_to_disbursed").is(":checked")) {
      $("#sync_disbursed_fields").show();
    } else {
      $("#sync_disbursed_fields").hide();
      $("#ada_no").val("");
      $("#or_no").val("");
      $("#or_date").val("");
    }
  }

  $("#sync_to_disbursed").on("change", function() {
    toggleSyncFields();
  });

  $("#or_date").datepicker({
    changeMonth: true,
    changeYear: true,
    dateFormat: "yy-mm-dd"
  });

  toggleSyncFields();

$( "#signupForm1" ).validate( {
				rules: {
					submitdate: "required",
          scholarship_program: "required",
          scholarship_academic_year: "required",
          scholarship_semester: "required",
  					ada_no: {
  						required: function() { return $("#sync_to_disbursed").is(":checked"); }
  					},
  					or_no: {
  						required: function() { return $("#sync_to_disbursed").is(":checked"); }
  					},
					
					paid: {
						required: true,
						digits: true,
						max:'.$res['balance'].'
					}	
					
					
				},
				errorElement: "em",
				errorPlacement: function ( error, element ) {
					// Add the `help-block` class to the error element
					error.addClass( "help-block" );

					// Add `has-feedback` class to the parent div.form-group
					// in order to add icons to inputs
					element.parents( ".col-sm-10" ).addClass( "has-feedback" );

					if ( element.prop( "type" ) === "checkbox" ) {
						error.insertAfter( element.parent( "label" ) );
					} else {
						error.insertAfter( element );
					}

					
					if ( !element.next( "span" )[ 0 ] ) {
						$( "<span class=\'glyphicon glyphicon-remove form-control-feedback\'></span>" ).insertAfter( element );
					}
				},
				success: function ( label, element ) {
					if ( !$( element ).next( "span" )[ 0 ] ) {
						$( "<span class=\'glyphicon glyphicon-ok form-control-feedback\'></span>" ).insertAfter( $( element ) );
					}
				},
				highlight: function ( element, errorClass, validClass ) {
					$( element ).parents( ".col-sm-10" ).addClass( "has-error" ).removeClass( "has-success" );
					$( element ).next( "span" ).addClass( "glyphicon-remove" ).removeClass( "glyphicon-ok" );
				},
				unhighlight: function ( element, errorClass, validClass ) {
					$( element ).parents( ".col-sm-10" ).addClass( "has-success" ).removeClass( "has-error" );
					$( element ).next( "span" ).addClass( "glyphicon-ok" ).removeClass( "glyphicon-remove" );
				}
			} );


//////////////////////////	
	
	
	
});

</script>
';

}else
{
echo "Something Goes Wrong! Try After sometime.";
}

$stmtStudent->close();


}

if(isset($_POST['req']) && $_POST['req']=='2') 
{

$sid = (isset($_POST['student']) && ctype_digit((string)$_POST['student'])) ? intval($_POST['student']) : 0;
$reportProgram = isset($_POST['report_program']) ? trim($_POST['report_program']) : '';
$reportAcademicYear = isset($_POST['report_academic_year']) ? trim($_POST['report_academic_year']) : '';
$reportSemester = isset($_POST['report_semester']) ? trim($_POST['report_semester']) : '';
$reportBatchLabel = isset($_POST['report_batch_label']) ? trim($_POST['report_batch_label']) : '';
$reportRegion = isset($_POST['report_region']) ? trim($_POST['report_region']) : '';
$reportBatchId = isset($_POST['report_batch_id']) ? trim($_POST['report_batch_id']) : '';

$stmtStudentInfo = $conn->prepare("SELECT s.pwd_no,s.student_id_no,s.sname,s.balance,s.fees,s.contact,COALESCE(NULLIF(b.year_level, ''), b.grade) AS year_level,s.joindate FROM student AS s, grade AS b WHERE (b.id=CAST(COALESCE(NULLIF(s.year_level, ''), s.grade) AS UNSIGNED) OR TRIM(COALESCE(NULLIF(s.year_level, ''), s.grade))=TRIM(COALESCE(NULLIF(b.year_level, ''), b.grade))) AND s.id = ?");
$stmtStudentInfo->bind_param("i", $sid);
$stmtStudentInfo->execute();
$sq = $stmtStudentInfo->get_result();

if($sq && $sq->num_rows>0)
{
  $sr = $sq->fetch_assoc();
  $safePwdNo = e($sr['pwd_no']);
  $safeStudentIdNo = e($sr['student_id_no']);
  $safeFullName = e($sr['sname']);
  $safeYearLevel = e($sr['year_level']);
  $safeReportContact = e($sr['contact']);

  echo '
<h4>Student Info</h4>
<div class="table-responsive">
<table class="table table-bordered">
<tr>
<th>PWD Number</th>
<td>'.$safePwdNo.'</td>
<th>ID Number</th>
<td>'.$safeStudentIdNo.'</td>
<th>Full Name</th>
<td>'.$safeFullName.'</td>
<th>Year Level</th>
<td>'.$safeYearLevel.'</td>
</tr>
<tr>
<th>Contact</th>
<td>'.$safeReportContact.'</td>
<th>Joined On</th>
<td>'.date("d-m-Y", strtotime($sr['joindate'])).'</td>
</tr>
</table>
</div>
';

  $feesSql = "SELECT paid, submitdate, transcation_remark, program, academic_year, semester, batch_label, region, billing_batch_id FROM fees_transaction WHERE stdid = ? AND COALESCE(record_type, 'billing') = 'billing'";
  $feesTypes = 'i';
  $feesParams = array($sid);

  if ($reportProgram !== '') {
    $feesSql .= " AND program LIKE ?";
    $feesTypes .= 's';
    $feesParams[] = '%' . $reportProgram . '%';
  }

  if ($reportAcademicYear !== '') {
    $feesSql .= " AND academic_year = ?";
    $feesTypes .= 's';
    $feesParams[] = $reportAcademicYear;
  }

  if ($reportSemester !== '') {
    $feesSql .= " AND semester LIKE ?";
    $feesTypes .= 's';
    $feesParams[] = '%' . $reportSemester . '%';
  }

  if ($reportBatchLabel !== '') {
    $feesSql .= " AND batch_label LIKE ?";
    $feesTypes .= 's';
    $feesParams[] = '%' . $reportBatchLabel . '%';
  }

  if ($reportRegion !== '') {
    $feesSql .= " AND region LIKE ?";
    $feesTypes .= 's';
    $feesParams[] = '%' . $reportRegion . '%';
  }

  if ($reportBatchId !== '') {
    if (ctype_digit($reportBatchId)) {
      $feesSql .= " AND billing_batch_id = ?";
      $feesTypes .= 'i';
      $feesParams[] = intval($reportBatchId);
    } else {
      $feesSql .= " AND 1 = 0";
    }
  }

  $stmtFees = $conn->prepare($feesSql);
  $fq = false;
  if ($stmtFees) {
    $bindValues = array($feesTypes);
    foreach ($feesParams as $k => $v) {
      $bindValues[] = &$feesParams[$k];
    }
    call_user_func_array(array($stmtFees, 'bind_param'), $bindValues);
    $stmtFees->execute();
    $fq = $stmtFees->get_result();
  }

  echo '
<h4>Fee Info</h4>
<div class="table-responsive">
<table class="table table-bordered">
    <thead>
      <tr>
        <th>Date</th>
        <th>Program</th>
        <th>Academic Year</th>
        <th>Semester</th>
        <th>Batch</th>
        <th>Region</th>
        <th>Batch ID</th>
        <th>Paid</th>
        <th>Remarks</th>
      </tr>
    </thead>
    <tbody>';

  if ($reportProgram !== '' || $reportAcademicYear !== '' || $reportSemester !== '' || $reportBatchLabel !== '' || $reportRegion !== '' || $reportBatchId !== '') {
    $safeReportProgram = e($reportProgram);
    $safeReportAcademicYear = e($reportAcademicYear);
    $safeReportSemester = e($reportSemester);
    $safeReportBatchLabel = e($reportBatchLabel);
    $safeReportRegion = e($reportRegion);
    $safeReportBatchId = e($reportBatchId);
    echo '<tr><td colspan="9"><strong>Filter:</strong> Program '.($safeReportProgram !== '' ? $safeReportProgram : 'Any').' | Academic Year '.($safeReportAcademicYear !== '' ? $safeReportAcademicYear : 'Any').' | Semester '.($safeReportSemester !== '' ? $safeReportSemester : 'Any').' | Batch '.($safeReportBatchLabel !== '' ? $safeReportBatchLabel : 'Any').' | Region '.($safeReportRegion !== '' ? $safeReportRegion : 'Any').' | Batch ID '.($safeReportBatchId !== '' ? $safeReportBatchId : 'Any').'</td></tr>';
  }

  $totapaid = 0;
  if ($fq) {
    while($res = $fq->fetch_assoc())
    {
      $totapaid += $res['paid'];
      $safeRemark = e($res['transcation_remark']);
      $safeProgram = e(isset($res['program']) ? $res['program'] : '');
      $safeAcademicYear = e(isset($res['academic_year']) ? $res['academic_year'] : '');
      $safeSemester = e(isset($res['semester']) ? $res['semester'] : '');
      $safeBatchLabel = e(isset($res['batch_label']) ? $res['batch_label'] : '');
      $safeRegion = e(isset($res['region']) ? $res['region'] : '');
      $safeBatchId = e(isset($res['billing_batch_id']) ? $res['billing_batch_id'] : '');
      echo '<tr>
        <td>'.date("d-m-Y", strtotime($res['submitdate'])).'</td>
        <td>'.$safeProgram.'</td>
        <td>'.$safeAcademicYear.'</td>
        <td>'.$safeSemester.'</td>
        <td>'.$safeBatchLabel.'</td>
        <td>'.$safeRegion.'</td>
        <td>'.$safeBatchId.'</td>
        <td>'.$res['paid'].'</td>
        <td>'.$safeRemark.'</td>
      </tr>';
    }
  }

  echo '
    </tbody>
  </table>
 </div> 
 
<table class="table" style="width:300px; margin-bottom:0;">
<tr>
<th style="border-top:0; width:140px;">Total Fees:</th>
<td style="border-top:0; white-space:nowrap; text-align:right;">'.'PHP '.number_format((float)$sr['fees'], 2).'</td>
</tr>

<tr>
<th style="border-top:0; width:140px;">Total Paid:</th>
<td style="border-top:0; white-space:nowrap; text-align:right;">'.'PHP '.number_format((float)$totapaid, 2).'</td>
</tr>

<tr>
<th style="border-top:0; width:140px;">Balance:</th>
<td style="border-top:0; white-space:nowrap; text-align:right;">'.'PHP '.number_format((float)$sr['balance'], 2).'</td>
</tr>
</table>
 ';

  if ($stmtFees) {
    $stmtFees->close();
  }
}
else
{
  echo 'No student found.';
}

$stmtStudentInfo->close();
 
}

if(isset($_POST['req']) && $_POST['req']=='3')
{
  $billingBatchId = (isset($_POST['billing_batch_id']) && ctype_digit((string)$_POST['billing_batch_id'])) ? intval($_POST['billing_batch_id']) : 0;

  if ($billingBatchId <= 0) {
    echo "Invalid billing batch.";
  } elseif (!table_exists($conn, 'billing_batch')) {
    echo "Billing batch table is not available.";
  } else {
    $batchStmt = $conn->prepare("SELECT id, program_batch_ref, program, academic_year, semester, batch_label, region, billing_date, billing_total_amount, scholar_count, status FROM billing_batch WHERE id = ? AND COALESCE(delete_status,'0')='0' LIMIT 1");
    if (!$batchStmt) {
      echo "Unable to load billing batch details.";
    } else {
      $batchStmt->bind_param('i', $billingBatchId);
      $batchStmt->execute();
      $batchRes = $batchStmt->get_result();
      $batch = $batchRes->fetch_assoc();
      $batchStmt->close();

      if (!$batch) {
        echo "Billing batch not found.";
      } else {
        $studentRows = array();
        $totalAmount = 0;
        $studentLookup = array();

        $listStmt = $conn->prepare("SELECT ft.stdid, ft.paid, ft.submitdate, ft.transcation_remark,
            s.sname, s.contact,
            COALESCE(NULLIF(s.year_level, ''), NULLIF(s.grade, ''), '') AS year_level
          FROM fees_transaction ft
          LEFT JOIN student s ON s.id = ft.stdid
          WHERE COALESCE(ft.record_type, 'billing') = 'billing' AND ft.billing_batch_id = ?
          ORDER BY s.sname ASC, ft.id ASC");

        if ($listStmt) {
          $listStmt->bind_param('i', $billingBatchId);
          $listStmt->execute();
          $listRes = $listStmt->get_result();
          while ($row = $listRes->fetch_assoc()) {
            $studentRows[] = $row;
            $totalAmount += floatval($row['paid']);
            $studentLookup[intval($row['stdid'])] = true;
          }
          $listStmt->close();
        }

        $actualScholarCount = count($studentLookup);
        $safeProgram = e($batch['program']);
        $safeAy = e($batch['academic_year']);
        $safeSemester = e($batch['semester']);
        $safeBatchLabel = e($batch['batch_label']);
        $safeRegion = e($batch['region']);
        $safeStatus = e($batch['status']);
        $safeBatchId = intval($batch['id']);
        $csrf = e(csrf_token());

        echo '<h4>Billing Batch #'.$safeBatchId.'</h4>';
        echo '<div class="table-responsive"><table class="table table-bordered"><tbody>';
        echo '<tr><th style="width:160px;">Program</th><td>'.$safeProgram.'</td><th style="width:160px;">Academic Year</th><td>'.$safeAy.'</td></tr>';
        echo '<tr><th>Program Billing ID</th><td>'.e(isset($batch['program_batch_ref']) && trim((string)$batch['program_batch_ref']) !== '' ? $batch['program_batch_ref'] : 'N/A').'</td><th>Batch ID</th><td>'.$safeBatchId.'</td></tr>';
        echo '<tr><th>Semester</th><td>'.$safeSemester.'</td><th>Batch</th><td>'.$safeBatchLabel.'</td></tr>';
        echo '<tr><th>Region</th><td>'.$safeRegion.'</td><th>Billing Date</th><td>'.e($batch['billing_date']).'</td></tr>';
        echo '<tr><th>Scholars (Actual)</th><td>'.$actualScholarCount.'</td><th>Status</th><td>'.$safeStatus.'</td></tr>';
        echo '<tr><th>Batch Total</th><td>PHP '.number_format(floatval($batch['billing_total_amount']), 2).'</td><th>Linked Rows Total</th><td>PHP '.number_format($totalAmount, 2).'</td></tr>';
        echo '</tbody></table></div>';

        echo '<h4>Students Under This Batch</h4>';
        echo '<div class="table-responsive"><table class="table table-bordered">';
        echo '<thead><tr><th>Student</th><th>Contact</th><th>Year Level</th><th>Billing Date</th><th>Amount</th><th>Remark</th></tr></thead><tbody>';

        if (count($studentRows) === 0) {
          echo '<tr><td colspan="6">No student billing rows found for this batch yet.</td></tr>';
        } else {
          foreach ($studentRows as $row) {
            $safeStudent = e((($row['sname'] !== '' && $row['sname'] !== null) ? $row['sname'] : 'Unknown') . ' (' . $row['stdid'] . ')');
            $safeContact = e($row['contact']);
            $safeYearLevel = e($row['year_level']);
            $safeSubmitDate = e($row['submitdate']);
            $safeRemark = e($row['transcation_remark']);
            echo '<tr>';
            echo '<td>'.$safeStudent.'</td>';
            echo '<td>'.$safeContact.'</td>';
            echo '<td>'.$safeYearLevel.'</td>';
            echo '<td>'.$safeSubmitDate.'</td>';
            echo '<td>PHP '.number_format(floatval($row['paid']), 2).'</td>';
            echo '<td>'.$safeRemark.'</td>';
            echo '</tr>';
          }
        }

        echo '</tbody></table></div>';

        echo '<h4>Add Students to This Batch</h4>';
        echo '<form action="fees.php" method="post" enctype="multipart/form-data" class="form-inline" style="margin-bottom:12px;">';
        echo '<input type="hidden" name="csrf_token" value="'.$csrf.'" />';
        echo '<input type="hidden" name="batch_action" value="upload_batch_students" />';
        echo '<input type="hidden" name="billing_batch_id" value="'.$safeBatchId.'" />';
        echo '<div class="form-group">';
        echo '<label for="batch_students_csv" style="display:block; margin-bottom:5px;">Students CSV (student_id, name, course, year, amount)</label>';
        echo '<input type="file" id="batch_students_csv" name="batch_students_csv" class="form-control" accept=".csv" required />';
        echo '</div>';
        echo '<button type="submit" class="btn btn-success" style="margin-left:8px; margin-top:24px; border-radius:0%;">Upload Students</button>';
        echo '</form>';

        echo '<a href="disbursed_entry.php?billing_batch_id='.$safeBatchId.'" class="btn btn-primary btn-sm" style="border-radius:0%;">Open Disbursed Completion</a>';
      }
    }
  }
}

if(isset($_POST['req']) && $_POST['req']=='4')
{
  $billingBatchId = (isset($_POST['billing_batch_id']) && ctype_digit((string)$_POST['billing_batch_id'])) ? intval($_POST['billing_batch_id']) : 0;

  if ($billingBatchId <= 0) {
    echo "Invalid billing batch.";
  } else {
    $stmt = $conn->prepare("SELECT id, program, academic_year, semester, batch_label, region, billing_date, billing_total_amount FROM billing_batch WHERE id = ? AND COALESCE(delete_status,'0')='0' LIMIT 1");
    if (!$stmt) {
      echo "Unable to load billing batch.";
    } else {
      $stmt->bind_param('i', $billingBatchId);
      $stmt->execute();
      $res = $stmt->get_result();
      $batch = $res->fetch_assoc();
      $stmt->close();

      if (!$batch) {
        echo "Billing batch not found.";
      } else {
        $programOptions = get_program_options($conn);
        if (!in_array($batch['program'], $programOptions, true)) {
          array_unshift($programOptions, $batch['program']);
        }

        $academicYearOptions = get_academic_year_options($conn);
        if (!in_array($batch['academic_year'], $academicYearOptions, true)) {
          array_unshift($academicYearOptions, $batch['academic_year']);
        }

        $semesterOptions = get_semester_options();
        if (!in_array($batch['semester'], $semesterOptions, true)) {
          array_unshift($semesterOptions, $batch['semester']);
        }

        echo '<h4>Edit Billing Batch #'.intval($batch['id']).'</h4>';
        echo '<form action="fees.php" method="post">';
        echo '<input type="hidden" name="csrf_token" value="'.e(csrf_token()).'" />';
        echo '<input type="hidden" name="batch_action" value="edit_batch" />';
        echo '<input type="hidden" name="billing_batch_id" value="'.intval($batch['id']).'" />';

        echo '<div class="form-group"><label>Program</label><select name="program" class="form-control" required>';
        foreach ($programOptions as $optProgram) {
          echo '<option value="'.e($optProgram).'" '.(($batch['program'] === $optProgram) ? 'selected="selected"' : '').'>'.e($optProgram).'</option>';
        }
        echo '</select></div>';

        echo '<div class="form-group"><label>Academic Year</label><select name="academic_year" class="form-control" required>';
        foreach ($academicYearOptions as $optYear) {
          echo '<option value="'.e($optYear).'" '.(($batch['academic_year'] === $optYear) ? 'selected="selected"' : '').'>'.e($optYear).'</option>';
        }
        echo '</select></div>';

        echo '<div class="form-group"><label>Semester</label><select name="semester" class="form-control" required>';
        foreach ($semesterOptions as $optSemester) {
          echo '<option value="'.e($optSemester).'" '.(($batch['semester'] === $optSemester) ? 'selected="selected"' : '').'>'.e($optSemester).'</option>';
        }
        echo '</select></div>';

        echo '<div class="form-group"><label>Batch</label><input type="text" name="batch_label" class="form-control" value="'.e($batch['batch_label']).'" required /></div>';
        echo '<div class="form-group"><label>Region</label><input type="text" name="region" class="form-control" value="'.e($batch['region']).'" required /></div>';
        echo '<div class="form-group"><label>Billing Date</label><input type="date" name="billing_date" class="form-control" value="'.e($batch['billing_date']).'" required /></div>';
        echo '<div class="form-group"><label>Billing Total</label><input type="text" name="billing_total_amount" class="form-control" value="'.e($batch['billing_total_amount']).'" required /></div>';
        echo '<button type="submit" class="btn btn-info" style="border-radius:0%;">Save Batch Changes</button>';
        echo '</form>';
      }
    }
  }
}

if(isset($_POST['req']) && $_POST['req']=='5')
{
  $billingBatchId = (isset($_POST['billing_batch_id']) && ctype_digit((string)$_POST['billing_batch_id'])) ? intval($_POST['billing_batch_id']) : 0;

  if ($billingBatchId <= 0) {
    echo "Invalid billing batch.";
  } else {
    $stmt = $conn->prepare("SELECT id, program, academic_year, semester, batch_label, region FROM billing_batch WHERE id = ? AND COALESCE(delete_status,'0')='0' LIMIT 1");
    if (!$stmt) {
      echo "Unable to load billing batch.";
    } else {
      $stmt->bind_param('i', $billingBatchId);
      $stmt->execute();
      $res = $stmt->get_result();
      $batch = $res->fetch_assoc();
      $stmt->close();

      if (!$batch) {
        echo "Billing batch not found.";
      } else {
        echo '<h4>Archive Billing Batch #'.intval($batch['id']).'</h4>';
        echo '<p>This will archive the batch and hide it from active Billing Records list.</p>';
        echo '<p><strong>Program:</strong> '.e($batch['program']).' | <strong>AY:</strong> '.e($batch['academic_year']).' | <strong>Semester:</strong> '.e($batch['semester']).' | <strong>Batch:</strong> '.e($batch['batch_label']).' | <strong>Region:</strong> '.e($batch['region']).'</p>';
        echo '<form action="fees.php" method="post">';
        echo '<input type="hidden" name="csrf_token" value="'.e(csrf_token()).'" />';
        echo '<input type="hidden" name="batch_action" value="archive_batch" />';
        echo '<input type="hidden" name="billing_batch_id" value="'.intval($batch['id']).'" />';
        echo '<button type="submit" class="btn btn-danger" style="border-radius:0%;">Confirm Archive</button>';
        echo '</form>';
      }
    }
  }
}
		
		 
			
			
	

?>