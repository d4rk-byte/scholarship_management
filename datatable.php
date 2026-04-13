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

function ensure_billing_batch_schema_for_datatable($conn)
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

ensure_billing_batch_schema_for_datatable($conn);


if($_GET['type']=="feesearch")
{
	$aColumns = array(
		'b.program',
		'b.academic_year',
		'b.semester',
		'b.batch_label',
		'b.region',
		'b.billing_date',
		'COALESCE(fs.actual_scholars, 0)',
		'b.billing_total_amount',
		'b.program_batch_ref',
		'b.status',
		'b.id'
	);
	$aSelectColumns = $aColumns;
	$aSelectColumns[] = 'COALESCE(fs.actual_scholars, 0) AS actual_scholars';
	
	/* Indexed column (used for fast and accurate table cardinality) */
	$sIndexColumn = "b.id";
	
	/* DB table to use */
	$sTable = " billing_batch as b
		LEFT JOIN (
			SELECT billing_batch_id, COUNT(DISTINCT stdid) AS actual_scholars
			FROM fees_transaction
			WHERE COALESCE(record_type, 'billing') = 'billing'
			GROUP BY billing_batch_id
		) fs ON fs.billing_batch_id = b.id ";
	
	
	
	/* 
	 * Paging
	 */
	$sLimit = "";
	if ( isset( $_GET['iDisplayStart'] ) && $_GET['iDisplayLength'] != '-1' )
	{
		$sLimit = "LIMIT ".mysqli_real_escape_string($conn,$_GET['iDisplayStart'] ).", ".
			mysqli_real_escape_string($conn, $_GET['iDisplayLength'] );
	}
	
	
	/*
	 * Ordering
	 */
	 $sOrder = "";
	if ( isset( $_GET['iSortCol_0'] ) )
	{
		$sOrder = "ORDER BY  ";
		for ( $i=0 ; $i<intval( $_GET['iSortingCols'] ) ; $i++ )
		{
			if ( $_GET[ 'bSortable_'.intval($_GET['iSortCol_'.$i]) ] == "true" )
			{
				$sOrder .= $aColumns[ intval( $_GET['iSortCol_'.$i] ) ]."
				 	".mysqli_real_escape_string($conn, $_GET['sSortDir_'.$i] ) .", ";
			}
		}
		
		$sOrder = substr_replace( $sOrder, "", -2 );
		if ( $sOrder == "ORDER BY" )
		{
			$sOrder = "";
		}
	}
	
	$cond = "";
	$condArr = array();
	$billingProgram = isset($_GET['billing_program']) ? trim($_GET['billing_program']) : '';
	$billingAcademicYear = isset($_GET['billing_academic_year']) ? trim($_GET['billing_academic_year']) : '';
	$billingSemester = isset($_GET['billing_semester']) ? trim($_GET['billing_semester']) : '';
	$billingBatch = isset($_GET['billing_batch']) ? trim($_GET['billing_batch']) : '';
	$billingRegion = isset($_GET['billing_region']) ? trim($_GET['billing_region']) : '';
	$billingBatchId = isset($_GET['billing_batch_id']) ? trim($_GET['billing_batch_id']) : '';
	$billingDateFrom = isset($_GET['billing_date_from']) ? trim($_GET['billing_date_from']) : '';
	$billingDateTo = isset($_GET['billing_date_to']) ? trim($_GET['billing_date_to']) : '';
	$billingStatus = isset($_GET['billing_status']) ? trim($_GET['billing_status']) : '';

	if($billingProgram !== '')
	{
		$condArr[] = "b.program LIKE '%".mysqli_real_escape_string($conn, $billingProgram)."%'";
	}

	if($billingAcademicYear !== '')
	{
		$condArr[] = "b.academic_year LIKE '%".mysqli_real_escape_string($conn, $billingAcademicYear)."%'";
	}

	if($billingSemester !== '')
	{
		$condArr[] = "b.semester LIKE '%".mysqli_real_escape_string($conn, $billingSemester)."%'";
	}

	if($billingBatch !== '')
	{
		$condArr[] = "b.batch_label LIKE '%".mysqli_real_escape_string($conn, $billingBatch)."%'";
	}

	if($billingRegion !== '')
	{
		$condArr[] = "b.region LIKE '%".mysqli_real_escape_string($conn, $billingRegion)."%'";
	}

	if($billingBatchId !== '')
	{
		if(ctype_digit($billingBatchId)) {
			$condArr[] = "b.id = '".mysqli_real_escape_string($conn, $billingBatchId)."'";
		} else {
			$condArr[] = "1=0";
		}
	}

	if($billingDateFrom !== '')
	{
		$condArr[] = "b.billing_date >= '".mysqli_real_escape_string($conn, $billingDateFrom)."'";
	}

	if($billingDateTo !== '')
	{
		$condArr[] = "b.billing_date <= '".mysqli_real_escape_string($conn, $billingDateTo)."'";
	}

	if($billingStatus !== '')
	{
		$statusLower = strtolower($billingStatus);
		if(in_array($statusLower, array('open','in_progress','completed'), true)) {
			$condArr[] = "b.status = '".mysqli_real_escape_string($conn, $statusLower)."'";
		} else {
			$condArr[] = "1=0";
		}
	}
	if(count($condArr)>0)
	{
	$cond = " and ( ".implode(" and ",$condArr)." )";
	}
	 
	$mycount = count($aColumns);
	 
	$sWhere = " WHERE COALESCE(b.delete_status, '0')='0' ";
	if ( isset($_GET['sSearch'])&& $_GET['sSearch'] != "" )
	{
	    
		$sWhere = $sWhere." and (";
		for ( $i=0 ; $i<$mycount ; $i++ )
		{
		    
			$sWhere .= $aColumns[$i]." LIKE '%".mysqli_real_escape_string($conn, $_GET['sSearch'] )."%' OR ";
		}
		$sWhere = substr_replace( $sWhere, "", -3 );
		$sWhere .= ')';
	}
	
	/* Individual column filtering 
	for ( $i=0 ; $i<count($aColumns) ; $i++ )
	{
		if ( $_GET['bSearchable_'.$i] == "true" && $_GET['sSearch_'.$i] != '' )
		{
			if ( $sWhere == "" )
			{
				$sWhere = "WHERE ";
			}
			else
			{
				$sWhere .= " AND ";
			}
			$sWhere .= $aColumns[$i]." LIKE '%".mysqli_real_escape_string($conn,$_GET['sSearch_'.$i])."%' ";
		}
	}*/
	
	
	/*
	 * SQL queries
	 * Get data to display
	 */
	$sQuery = "
		SELECT SQL_CALC_FOUND_ROWS   ".implode(", ", $aSelectColumns)."
		FROM   ".$sTable."	".$sWhere.$cond." ".$sOrder." ".$sLimit;
	
	$rResult = $conn->query($sQuery) or die(mysqli_error($conn));
	
	/* Data set length after filtering */
	$sQuery = "
		SELECT FOUND_ROWS() as rr
	";
	$rResultFilterTotal = $conn->query( $sQuery) or die(mysqli_error($conn));
	$aResultFilterTotal = $rResultFilterTotal->fetch_assoc();
	$iFilteredTotal = $aResultFilterTotal['rr'];
	
	/* Total data set length */
	$sQuery = "SELECT COUNT(".$sIndexColumn.") as cc
		FROM   ".$sTable." WHERE COALESCE(b.delete_status, '0')='0' ";
	$rResultTotal = $conn->query( $sQuery ) or die(mysqli_error($conn));
	$aResultTotal = $rResultTotal->fetch_assoc();
	$iTotal = $aResultTotal['cc'];
	
	
	/*
	 * Output
	 */
	 
	if(isset($_GET['sEcho'])) 
	{
	$output = array(
		"sEcho" => intval($_GET['sEcho']),
		"iTotalRecords" => $iTotal,
		"iTotalDisplayRecords" => $iFilteredTotal,
		"aaData" => array()
	);
	}else
	{
	 $output = array(
		
		"iTotalRecords" => $iTotal,
		"iTotalDisplayRecords" => $iFilteredTotal,
		"aaData" => array()
	);
	
	}
	
     $row =array();
	while ( $aRow = $rResult->fetch_assoc()  )
	{
		$status = isset($aRow['status']) ? strtolower(trim((string)$aRow['status'])) : 'open';
		$statusLabel = 'Open';
		$statusBadgeClass = 'label-default';

		if ($status === 'completed') {
			$statusLabel = 'Completed';
			$statusBadgeClass = 'label-success';
		} elseif ($status === 'in_progress') {
			$statusLabel = 'In Progress';
			$statusBadgeClass = 'label-warning';
		} elseif ($status === 'archived') {
			$statusLabel = 'Archived';
			$statusBadgeClass = 'label-danger';
		}

		$billingDate = '-';
		if (isset($aRow['billing_date']) && $aRow['billing_date'] !== '' && $aRow['billing_date'] !== '0000-00-00') {
			$billingDate = date("d M y", strtotime($aRow['billing_date']));
		}

		$batchId = intval($aRow['id']);
		$actionButtons = '<div class="billing-row-actions" role="group" aria-label="Billing batch actions">'
			. '<a class="btn btn-primary btn-xs billing-row-action" href="fees.php?view_batch_id='.$batchId.'" title="View" aria-label="View"><i class="fa fa-users"></i></a>'
			. '<button class="btn btn-info btn-xs billing-row-action" onclick="javascript:GetBillingBatchEditForm('.$batchId.')" title="Edit" aria-label="Edit"><i class="fa fa-pencil"></i></button>'
			. '<button class="btn btn-danger btn-xs billing-row-action" onclick="javascript:DeleteBillingBatchForm('.$batchId.')" title="Delete" aria-label="Delete"><i class="fa fa-trash"></i></button>'
			. '</div>';

		$row = array(
					e(isset($aRow['program']) ? $aRow['program'] : ''),
					e(isset($aRow['academic_year']) ? $aRow['academic_year'] : ''),
					e(isset($aRow['semester']) ? $aRow['semester'] : ''),
					e(isset($aRow['batch_label']) ? $aRow['batch_label'] : ''),
					e(isset($aRow['region']) ? $aRow['region'] : ''),
					$billingDate,
					intval(isset($aRow['actual_scholars']) ? $aRow['actual_scholars'] : 0),
					number_format(floatval(isset($aRow['billing_total_amount']) ? $aRow['billing_total_amount'] : 0), 2),
					e((isset($aRow['program_batch_ref']) && trim((string)$aRow['program_batch_ref']) !== '') ? $aRow['program_batch_ref'] : '-'),
					html_entity_decode('<span class="label '.$statusBadgeClass.'">'.e($statusLabel).'</span>'),
					html_entity_decode($actionButtons)
				);
		
		$output['aaData'][] =$row;
		
	}
	
	echo json_encode( $output );

}



if($_GET['type']=="report")
{
$aColumns = array('s.id', 's.sname', 's.balance', 's.fees', 'b.year_level', 's.contact', 's.joindate', 'fb.program', 'fb.academic_year', 'fb.semester', 'fb.batch_label', 'fb.region', 'fb.billing_batch_id');
	
	/* Indexed column (used for fast and accurate table cardinality) */
	$sIndexColumn = "s.id";
	
	/* DB table to use */
	$sTable = " student as s
		LEFT JOIN grade as b ON ((COALESCE(NULLIF(s.year_level, ''), s.grade) REGEXP '^[0-9]+$' AND b.id = CAST(COALESCE(NULLIF(s.year_level, ''), s.grade) AS UNSIGNED)) OR (NOT (COALESCE(NULLIF(s.year_level, ''), s.grade) REGEXP '^[0-9]+$') AND TRIM(COALESCE(NULLIF(s.year_level, ''), s.grade)) = TRIM(COALESCE(NULLIF(b.year_level, ''), b.grade))))
		LEFT JOIN (
			SELECT ft.stdid, ft.program, ft.academic_year, ft.semester, ft.batch_label, ft.region, ft.billing_batch_id
			FROM fees_transaction ft
			INNER JOIN (
				SELECT stdid, MAX(id) AS max_id
				FROM fees_transaction
				WHERE COALESCE(record_type, 'billing') = 'billing'
				GROUP BY stdid
			) latest ON latest.max_id = ft.id
		) fb ON fb.stdid = s.id ";
	
	
	
	/* 
	 * Paging
	 */
	$sLimit = "";
	if ( isset( $_GET['iDisplayStart'] ) && $_GET['iDisplayLength'] != '-1' )
	{
		$sLimit = "LIMIT ".mysqli_real_escape_string($conn,$_GET['iDisplayStart'] ).", ".
			mysqli_real_escape_string($conn, $_GET['iDisplayLength'] );
	}
	
	
	/*
	 * Ordering
	 */
	 $sOrder = "";
	if ( isset( $_GET['iSortCol_0'] ) )
	{
		$sOrder = "ORDER BY  ";
		for ( $i=0 ; $i<intval( $_GET['iSortingCols'] ) ; $i++ )
		{
			if ( $_GET[ 'bSortable_'.intval($_GET['iSortCol_'.$i]) ] == "true" )
			{
				$sOrder .= $aColumns[ intval( $_GET['iSortCol_'.$i] ) ]."
				 	".mysqli_real_escape_string($conn, $_GET['sSortDir_'.$i] ) .", ";
			}
		}
		
		$sOrder = substr_replace( $sOrder, "", -2 );
		if ( $sOrder == "ORDER BY" )
		{
			$sOrder = "";
		}
	}
	
	$cond = "";
	$condArr = array();
	if(isset($_GET['student']) && $_GET['student']!="")
	{
	$condArr[] = "s.sname like '%".mysqli_real_escape_string($conn,$_GET['student'])."%'";
	
	}
	
	$yearLevelFilter = '';
	if(isset($_GET['year_level']) && $_GET['year_level']!="") {
		$yearLevelFilter = $_GET['year_level'];
	} elseif(isset($_GET['grade']) && $_GET['grade']!="") {
		$yearLevelFilter = $_GET['grade'];
	}

	if($yearLevelFilter!=="")
	{
	$condArr[] = "b.id = '".mysqli_real_escape_string($conn,$yearLevelFilter)."'";
	
	}
	
	
	if(isset($_GET['doj']) && $_GET['doj']!="")
	{
	$Adate= explode(' ',$_GET['doj']);
    $month = $Adate[0];
    $year = $Adate[1];
	$months = array('January'=>'01','February'=>'02','March'=>'03','April'=>'04','May'=>'05','June'=>'06','July'=>'07','August'=>'08','September'=>'09','October'=>'10','November'=>'11','December'=>'12');
	
	$doj = $months[$month].'-'.$year;	
	$condArr[] = " DATE_FORMAT(s.joindate, '%m-%Y') = '".$doj."'";
	
	}

	$billingProgram = isset($_GET['billing_program']) ? trim($_GET['billing_program']) : '';
	$billingAcademicYear = isset($_GET['billing_academic_year']) ? trim($_GET['billing_academic_year']) : '';
	$billingSemester = isset($_GET['billing_semester']) ? trim($_GET['billing_semester']) : '';
	$billingBatch = isset($_GET['billing_batch']) ? trim($_GET['billing_batch']) : '';
	$billingRegion = isset($_GET['billing_region']) ? trim($_GET['billing_region']) : '';
	$billingBatchId = isset($_GET['billing_batch_id']) ? trim($_GET['billing_batch_id']) : '';

	if($billingProgram !== '' || $billingAcademicYear !== '' || $billingSemester !== '' || $billingBatch !== '' || $billingRegion !== '' || $billingBatchId !== '')
	{
		$existsCond = array(
			"ft.stdid = s.id",
			"COALESCE(ft.record_type, 'billing') = 'billing'"
		);

		if($billingProgram !== '')
		{
			$existsCond[] = "ft.program LIKE '%".mysqli_real_escape_string($conn, $billingProgram)."%'";
		}

		if($billingAcademicYear !== '')
		{
			$existsCond[] = "ft.academic_year = '".mysqli_real_escape_string($conn, $billingAcademicYear)."'";
		}

		if($billingSemester !== '')
		{
			$existsCond[] = "ft.semester LIKE '%".mysqli_real_escape_string($conn, $billingSemester)."%'";
		}

		if($billingBatch !== '')
		{
			$existsCond[] = "ft.batch_label LIKE '%".mysqli_real_escape_string($conn, $billingBatch)."%'";
		}

		if($billingRegion !== '')
		{
			$existsCond[] = "ft.region LIKE '%".mysqli_real_escape_string($conn, $billingRegion)."%'";
		}

		if($billingBatchId !== '')
		{
			if(ctype_digit($billingBatchId)) {
				$existsCond[] = "ft.billing_batch_id = '".mysqli_real_escape_string($conn, $billingBatchId)."'";
			} else {
				$existsCond[] = "1=0";
			}
		}

		$condArr[] = "EXISTS (SELECT 1 FROM fees_transaction ft WHERE ".implode(" and ", $existsCond).")";
	}
	if(count($condArr)>0)
	{
	$cond = " and ( ".implode(" and ",$condArr)." )";
	}
	 
	$mycount = count($aColumns);
	 
	$sWhere = " WHERE s.delete_status='0'  ";
	if ( isset($_GET['sSearch'])&& $_GET['sSearch'] != "" )
	{
	    
		$sWhere = $sWhere." and (";
		for ( $i=0 ; $i<$mycount ; $i++ )
		{
		    
			$sWhere .= $aColumns[$i]." LIKE '%".mysqli_real_escape_string($conn, $_GET['sSearch'] )."%' OR ";
		}
		$sWhere = substr_replace( $sWhere, "", -3 );
		$sWhere .= ')';
	}
	
	/* Individual column filtering 
	for ( $i=0 ; $i<count($aColumns) ; $i++ )
	{
		if ( $_GET['bSearchable_'.$i] == "true" && $_GET['sSearch_'.$i] != '' )
		{
			if ( $sWhere == "" )
			{
				$sWhere = "WHERE ";
			}
			else
			{
				$sWhere .= " AND ";
			}
			$sWhere .= $aColumns[$i]." LIKE '%".mysqli_real_escape_string($conn,$_GET['sSearch_'.$i])."%' ";
		}
	}*/
	
	
	/*
	 * SQL queries
	 * Get data to display
	 */
	$sQuery = "
		SELECT SQL_CALC_FOUND_ROWS   ".implode(", ", $aColumns)."
		FROM   ".$sTable."	".$sWhere.$cond." ".$sOrder." ".$sLimit;
	
	$rResult = $conn->query($sQuery) or die(mysqli_error($conn));
	
	/* Data set length after filtering */
	$sQuery = "
		SELECT FOUND_ROWS() as rr
	";
	$rResultFilterTotal = $conn->query( $sQuery) or die(mysqli_error($conn));
	$aResultFilterTotal = $rResultFilterTotal->fetch_assoc();
	$iFilteredTotal = $aResultFilterTotal['rr'];
	
	/* Total data set length */
	$sQuery = "SELECT COUNT(".$sIndexColumn.") as cc
		FROM   ".$sTable." WHERE s.delete_status='0'   ";
	$rResultTotal = $conn->query( $sQuery ) or die(mysqli_error($conn));
	$aResultTotal = $rResultTotal->fetch_assoc();
	$iTotal = $aResultTotal['cc'];
	
	
	/*
	 * Output
	 */
	 
	if(isset($_GET['sEcho'])) 
	{
	$output = array(
		"sEcho" => intval($_GET['sEcho']),
		"iTotalRecords" => $iTotal,
		"iTotalDisplayRecords" => $iFilteredTotal,
		"aaData" => array()
	);
	}else
	{
	 $output = array(
		
		"iTotalRecords" => $iTotal,
		"iTotalDisplayRecords" => $iFilteredTotal,
		"aaData" => array()
	);
	
	}
	
     $row =array();
	while ( $aRow = $rResult->fetch_assoc()  )
	{
		$displayProgram = (isset($aRow['program']) && trim((string)$aRow['program']) !== '') ? $aRow['program'] : '-';
		$displayAcademicYear = (isset($aRow['academic_year']) && trim((string)$aRow['academic_year']) !== '') ? $aRow['academic_year'] : '-';
		$displaySemester = (isset($aRow['semester']) && trim((string)$aRow['semester']) !== '') ? $aRow['semester'] : '-';
		$displayBatch = (isset($aRow['batch_label']) && trim((string)$aRow['batch_label']) !== '') ? $aRow['batch_label'] : '-';
		$displayRegion = (isset($aRow['region']) && trim((string)$aRow['region']) !== '') ? $aRow['region'] : '-';
		$displayBatchId = (isset($aRow['billing_batch_id']) && trim((string)$aRow['billing_batch_id']) !== '') ? $aRow['billing_batch_id'] : '-';
		
		$row = array(
                    html_entity_decode($aRow['sname'].'<br/>'.$aRow['contact']),
                    $displayProgram,
					$displayAcademicYear,
					$displaySemester,
					$displayBatch,
					$displayRegion,
					$displayBatchId,
                    $aRow['fees'],
					$aRow['balance'],
					$aRow['year_level'],
					date("d M y", strtotime($aRow['joindate'])),
                    
					html_entity_decode('<button class="btn btn-success btn-sm billing-row-action" onclick="javascript:GetFeeForm('.$aRow['id'].')">Check Report</button>')
										
                );
		
		$output['aaData'][] =$row;
		
	}
	
	echo json_encode( $output );

}

?>