<?php $page='report';
include("php/dbconnect.php");
include("php/checklogin.php");

function get_distinct_billing_batch_values($conn, $column)
{
  $allowed = array('batch_label', 'region');
  if (!in_array($column, $allowed, true)) {
    return array();
  }

  if (!table_exists($conn, 'billing_batch')) {
    return array();
  }

  $values = array();
  $sql = "SELECT DISTINCT TRIM(`{$column}`) AS value
      FROM billing_batch
      WHERE COALESCE(TRIM(`{$column}`), '') <> ''
      ORDER BY value ASC";
  $result = $conn->query($sql);
  if ($result) {
    while ($row = $result->fetch_assoc()) {
      if (isset($row['value'])) {
        $values[] = $row['value'];
      }
    }
    $result->free();
  }

  return $values;
}

function get_billing_batch_context_rows($conn)
{
  if (!table_exists($conn, 'billing_batch')) {
    return array();
  }

  $rows = array();
  $sql = "SELECT DISTINCT
        TRIM(program) AS program,
        TRIM(academic_year) AS academic_year,
        TRIM(semester) AS semester,
        TRIM(batch_label) AS batch_label,
        TRIM(region) AS region
      FROM billing_batch
      WHERE COALESCE(TRIM(program), '') <> ''
        AND COALESCE(TRIM(academic_year), '') <> ''
        AND COALESCE(TRIM(semester), '') <> ''
      ORDER BY program ASC, academic_year ASC, semester ASC, batch_label ASC, region ASC";
  $result = $conn->query($sql);
  if ($result) {
    while ($row = $result->fetch_assoc()) {
      $rows[] = $row;
    }
    $result->free();
  }

  return $rows;
}

$selectedYearLevel = isset($_GET['year_level']) ? $_GET['year_level'] : '';
$selectedProgram = isset($_GET['billing_program']) ? trim($_GET['billing_program']) : '';
$selectedAcademicYear = isset($_GET['billing_academic_year']) ? trim($_GET['billing_academic_year']) : '';
$selectedSemester = isset($_GET['billing_semester']) ? trim($_GET['billing_semester']) : '';
$selectedBatchLabel = isset($_GET['billing_batch']) ? trim($_GET['billing_batch']) : '';
$selectedRegion = isset($_GET['billing_region']) ? trim($_GET['billing_region']) : '';
$selectedBatchId = isset($_GET['billing_batch_id']) ? trim($_GET['billing_batch_id']) : '';

$programFilterOptions = get_program_options($conn);
if ($selectedProgram !== '' && !in_array($selectedProgram, $programFilterOptions, true)) {
  array_unshift($programFilterOptions, $selectedProgram);
}

$academicYearOptions = get_academic_year_options($conn);
if ($selectedAcademicYear !== '' && !in_array($selectedAcademicYear, $academicYearOptions, true)) {
  array_unshift($academicYearOptions, $selectedAcademicYear);
}

$semesterFilterOptions = get_semester_options();
if ($selectedSemester !== '' && !in_array($selectedSemester, $semesterFilterOptions, true)) {
  array_unshift($semesterFilterOptions, $selectedSemester);
}

$batchFilterOptions = get_distinct_billing_batch_values($conn, 'batch_label');
if ($selectedBatchLabel !== '' && !in_array($selectedBatchLabel, $batchFilterOptions, true)) {
  array_unshift($batchFilterOptions, $selectedBatchLabel);
}

$regionFilterOptions = get_distinct_billing_batch_values($conn, 'region');
if ($selectedRegion !== '' && !in_array($selectedRegion, $regionFilterOptions, true)) {
  array_unshift($regionFilterOptions, $selectedRegion);
}

$billingBatchContextRows = get_billing_batch_context_rows($conn);
$yearLevelOptions = get_year_level_options($conn);

?>

<!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Scholarship Management System</title>

    <!-- BOOTSTRAP STYLES-->
    <link href="css/bootstrap.css" rel="stylesheet" />
    <!-- FONTAWESOME STYLES-->
    <link href="css/font-awesome.css" rel="stylesheet" />
       <!--CUSTOM BASIC STYLES-->
    <link href="css/basic.css" rel="stylesheet" />
    <!--CUSTOM MAIN STYLES-->
    <link href="css/custom.css" rel="stylesheet" />
    <!-- GOOGLE FONTS-->
    <link href='http://fonts.googleapis.com/css?family=Open+Sans' rel='stylesheet' type='text/css' />
	
	<link href="css/ui.css" rel="stylesheet" />
	<link href="css/jquery-ui-1.10.3.custom.min.css" rel="stylesheet" />	
	<link href="css/datepicker.css" rel="stylesheet" />	
	   <link href="css/datatable/datatable.css" rel="stylesheet" />
	   
    <script src="js/jquery-1.10.2.js"></script>	
    <script type='text/javascript' src='js/jquery/jquery-ui-1.10.1.custom.min.js'></script>
   <script type="text/javascript" src="js/validation/jquery.validate.min.js"></script>
 
		 <script src="js/dataTable/jquery.dataTables.min.js"></script>
		
		 
	
</head>
<?php
include("php/header.php");
?>
        <div id="page-wrapper">
            <div id="page-inner">
                <div class="row">
                    <div class="col-md-12">
                        <h1 class="page-head-line">View Reports
						
						</h1>

                    </div>
                </div>
				
				
	
		
		

<div class="row" style="margin-bottom:20px;">
<div class="col-md-12">
<fieldset class="scheduler-border" >
    <legend  class="scheduler-border">Search:</legend>
<form class="form-inline" role="form" id="searchform">
  <div class="form-group">
    <label for="email">Name</label>
    <input type="text" class="form-control" id="student" name="student">
  </div>
  
   <div class="form-group">
    <label for="email"> Date Of Joining </label>
    <input type="text" class="form-control" id="doj" name="doj" >
  </div>
  
  <div class="form-group">
    <label for="email"> Year Level </label>
    <select  class="form-control" id="year_level" name="year_level" >
		<option value="" >Select year level</option>
    <?php foreach ($yearLevelOptions as $optYearLevel) { ?>
      <option value="<?php echo intval($optYearLevel['id']); ?>" <?php echo ((string)$selectedYearLevel === (string)$optYearLevel['id']) ? 'selected="selected"' : ''; ?>><?php echo e($optYearLevel['label']); ?></option>
    <?php } ?>
	</select>
  </div>

  <div class="form-group">
    <label for="email"> Program </label>
    <select class="form-control" id="billing_program" name="billing_program">
      <option value="">Any Program</option>
      <?php foreach ($programFilterOptions as $optProgram) { ?>
        <option value="<?php echo e($optProgram); ?>" <?php echo ($selectedProgram === $optProgram) ? 'selected="selected"' : ''; ?>><?php echo e($optProgram); ?></option>
      <?php } ?>
    </select>
  </div>

  <div class="form-group">
    <label for="email"> Academic Year </label>
    <select class="form-control" id="billing_academic_year" name="billing_academic_year">
      <option value="">Any Academic Year</option>
        <?php foreach ($academicYearOptions as $optYear) { ?>
            <option value="<?php echo e($optYear); ?>" <?php echo ($selectedAcademicYear === $optYear) ? 'selected="selected"' : ''; ?>><?php echo e($optYear); ?></option>
        <?php } ?>
    </select>
  </div>

  <div class="form-group">
    <label for="email"> Semester </label>
    <select class="form-control" id="billing_semester" name="billing_semester">
      <option value="">Any Semester</option>
      <?php foreach ($semesterFilterOptions as $optSemester) { ?>
        <option value="<?php echo e($optSemester); ?>" <?php echo ($selectedSemester === $optSemester) ? 'selected="selected"' : ''; ?>><?php echo e($optSemester); ?></option>
      <?php } ?>
    </select>
  </div>

  <div class="form-group">
    <label for="email"> Batch </label>
    <select class="form-control" id="billing_batch" name="billing_batch">
      <option value="">Any Batch</option>
      <?php foreach ($batchFilterOptions as $optBatch) { ?>
        <option value="<?php echo e($optBatch); ?>" <?php echo ($selectedBatchLabel === $optBatch) ? 'selected="selected"' : ''; ?>><?php echo e($optBatch); ?></option>
      <?php } ?>
    </select>
  </div>

  <div class="form-group">
    <label for="email"> Region </label>
    <select class="form-control" id="billing_region" name="billing_region">
      <option value="">Any Region</option>
      <?php foreach ($regionFilterOptions as $optRegion) { ?>
        <option value="<?php echo e($optRegion); ?>" <?php echo ($selectedRegion === $optRegion) ? 'selected="selected"' : ''; ?>><?php echo e($optRegion); ?></option>
      <?php } ?>
    </select>
  </div>

  <div class="form-group">
    <label for="email"> Batch ID </label>
    <input type="text" class="form-control" id="billing_batch_id" name="billing_batch_id" placeholder="e.g. 12" value="<?php echo e($selectedBatchId); ?>" />
  </div>
  
   <button type="button" class="btn btn-success btn-sm" style="border-radius:0%" id="find" > Filter </button>
  <button type="reset" class="btn btn-danger btn-sm" style="border-radius:0%" id="clear" > Reset </button>
</form>
</fieldset>

</div>
</div>

<script type="text/javascript">
$(document).ready( function() {
var billingBatchContextRows = <?php echo json_encode($billingBatchContextRows, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

function uniqueSortedValues(values) {
  var seen = {};
  var out = [];
  for (var i = 0; i < values.length; i++) {
    var val = $.trim(values[i] || '');
    if (val !== '' && !seen[val]) {
      seen[val] = true;
      out.push(val);
    }
  }
  out.sort(function (a, b) {
    return a.localeCompare(b);
  });
  return out;
}

function refillSelect($select, placeholderText, values, keepValue) {
  $select.empty();
  $select.append($('<option>', { value: '', text: placeholderText }));

  for (var i = 0; i < values.length; i++) {
    $select.append($('<option>', { value: values[i], text: values[i] }));
  }

  if (keepValue && $.inArray(keepValue, values) !== -1) {
    $select.val(keepValue);
  } else {
    $select.val('');
  }
}

function filterContextRows() {
  var selectedProgram = $.trim($('#billing_program').val() || '');
  var selectedAcademicYear = $.trim($('#billing_academic_year').val() || '');
  var selectedSemester = $.trim($('#billing_semester').val() || '');

  return $.grep(billingBatchContextRows, function (row) {
    var rowProgram = $.trim((row.program || ''));
    var rowAcademicYear = $.trim((row.academic_year || ''));
    var rowSemester = $.trim((row.semester || ''));

    if (selectedProgram !== '' && rowProgram !== selectedProgram) {
      return false;
    }
    if (selectedAcademicYear !== '' && rowAcademicYear !== selectedAcademicYear) {
      return false;
    }
    if (selectedSemester !== '' && rowSemester !== selectedSemester) {
      return false;
    }
    return true;
  });
}

function refreshBatchAndRegionOptions() {
  var previousBatch = $.trim($('#billing_batch').val() || '');
  var previousRegion = $.trim($('#billing_region').val() || '');

  var contextRows = filterContextRows();
  var batchValues = uniqueSortedValues($.map(contextRows, function (row) { return row.batch_label || ''; }));

  refillSelect($('#billing_batch'), 'Any Batch', batchValues, previousBatch);

  var activeBatch = $.trim($('#billing_batch').val() || '');
  var rowsForRegion = contextRows;
  if (activeBatch !== '') {
    rowsForRegion = $.grep(contextRows, function (row) {
      return $.trim(row.batch_label || '') === activeBatch;
    });
  }

  var regionValues = uniqueSortedValues($.map(rowsForRegion, function (row) { return row.region || ''; }));
  refillSelect($('#billing_region'), 'Any Region', regionValues, previousRegion);
}

/*
$('#doj').datepicker( {
        changeMonth: true,
        changeYear: true,
        showButtonPanel: false,
        dateFormat: 'mm/yy',
        onClose: function(dateText, inst) { 
            $(this).datepicker('setDate', new Date(inst.selectedYear, inst.selectedMonth, 1));
        }
    });
	
*/
	
/******************/	
	 $("#doj").datepicker({
         
        changeMonth: true,
        changeYear: true,
        showButtonPanel: true,
        dateFormat: 'mm/yy',
        onClose: function(dateText, inst) {
            var month = $("#ui-datepicker-div .ui-datepicker-month :selected").val();
            var year = $("#ui-datepicker-div .ui-datepicker-year :selected").val();
            $(this).val($.datepicker.formatDate('MM yy', new Date(year, month, 1)));
        }
    });

    $("#doj").focus(function () {
        $(".ui-datepicker-calendar").hide();
        $("#ui-datepicker-div").position({
            my: "center top",
            at: "center bottom",
            of: $(this)
        });
    });

/*****************/
	
$('#student').autocomplete({
		      	source: function( request, response ) {
		      		$.ajax({
		      			url : 'ajx.php',
		      			dataType: "json",
						data: {
						   name_startsWith: request.term,
						   type: 'report'
						},
						 success: function( data ) {
						 
							 response( $.map( data, function( item ) {
							
								return {
									label: item,
									value: item
								}
							}));
						}
						
						
						
		      		});
		      	}
				/*,
		      	autoFocus: true,
		      	minLength: 0,
                 select: function( event, ui ) {
						  var abc = ui.item.label.split("-");
						  //alert(abc[0]);
						   $("#student").val(abc[0]);
						   return false;

						  },
                 */
  

						  
		      });

      $('#billing_program, #billing_academic_year, #billing_semester').on('change', function () {
      refreshBatchAndRegionOptions();
        });

      $('#billing_batch').on('change', function () {
      refreshBatchAndRegionOptions();
        });

      refreshBatchAndRegionOptions();
	

$('#find').click(function () {
mydatatable();
        });


$('#clear').click(function () {

$('#searchform')[0].reset();
refreshBatchAndRegionOptions();
mydatatable();
        });
		
function mydatatable()
{
        
              $("#subjectresult").html('<table class="table table-striped table-bordered table-hover" id="tSortable22"><thead><tr><th>Name/Contact</th><th>Program</th><th>Academic Year</th><th>Semester</th><th>Batch</th><th>Region</th><th>Batch ID</th><th>Fees</th><th>Balance</th><th>Year Level</th><th>DOJ</th><th>Action</th></tr></thead><tbody></tbody></table>');
			  
			    $("#tSortable22").dataTable({
							      'sPaginationType' : 'full_numbers',
							     "bLengthChange": false,
                  "bFilter": false,
                  "bInfo": false,
							       'bProcessing' : true,
							       'bServerSide': true,
							       'sAjaxSource': "datatable.php?"+$('#searchform').serialize()+"&type=report",
							       'aoColumnDefs': [{
                                   'bSortable': false,
                                   'aTargets': [-1] /* 1st one, start by the right */
                                                }]
                                   });


}
		
////////////////////////////
 $("#tSortable22").dataTable({
			     
                  'sPaginationType' : 'full_numbers',
				  "bLengthChange": false,
                  "bFilter": false,
                  "bInfo": false,
                  
                  'bProcessing' : true,
				  'bServerSide': true,
                  'sAjaxSource': "datatable.php?type=report",
				  
			      'aoColumnDefs': [{
                  'bSortable': false,
                  'aTargets': [-1] /* 1st one, start by the right */
              }]
            });

///////////////////////////		


	
});


function GetFeeForm(sid)
{

var reportProgram = $.trim($('#billing_program').val());
var reportAcademicYear = $.trim($('#billing_academic_year').val());
var reportSemester = $.trim($('#billing_semester').val());
var reportBatchLabel = $.trim($('#billing_batch').val());
var reportRegion = $.trim($('#billing_region').val());
var reportBatchId = $.trim($('#billing_batch_id').val());

$.ajax({
            type: 'post',
            url: 'getfeeform.php',
            data: {
              student:sid,
              req:'2',
              report_program:reportProgram,
              report_academic_year:reportAcademicYear,
              report_semester:reportSemester,
              report_batch_label:reportBatchLabel,
              report_region:reportRegion,
              report_batch_id:reportBatchId
            },
            success: function (data) {
              $('#formcontent').html(data);
			  $("#myModal").modal({backdrop: "static"});
            }
          });


}

</script>


		

<style>
#doj .ui-datepicker-calendar
{
display:none;
}

</style>
		
		<div class="panel panel-default">
                        <div class="panel-heading">
                            Manage Fees  
                        </div>
                        <div class="panel-body">
                            <div class="table-sorting table-responsive" id="subjectresult">
                                <table class="table table-striped table-bordered table-hover" id="tSortable22">
                                    <thead>
                                        <tr>
                                          
                                            <th>Name/Contact</th>                                            
                                      <th>Program</th>
                                      <th>Academic Year</th>
                                      <th>Semester</th>
                                      <th>Batch</th>
                                      <th>Region</th>
                                      <th>Batch ID</th>
                                            <th>Fees</th>
                                          <th>Balance</th>
                                          <th>Year Level</th>
                                          <th>DOJ</th>
                                          <th>Action</th>
                                        </tr>
                                    </thead>
                                    
                                    <tbody>
								                      </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                     
	
	<!-------->
	
	<!-- Modal -->
  <div class="modal fade" id="myModal" role="dialog">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <button type="button" class="close" data-dismiss="modal">&times;</button>
          <h4 class="modal-title">Fee Report</h4>
        </div>
        <div class="modal-body" id="formcontent">
        
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-danger" style="border-radius:0%" data-dismiss="modal">Close</button>
          <button type="button" class="btn btn-danger" style="border-radius:0%" data-dismiss="modal">print</button>
        </div>
      </div>
    </div>
  </div>

	
    <!--------->
    			
            
            </div>
            <!-- /. PAGE INNER  -->
        </div>
        <!-- /. PAGE WRAPPER  -->
    </div>
    <!-- /. WRAPPER  -->
   
  
    <!-- BOOTSTRAP SCRIPTS -->
    <script src="js/bootstrap.js"></script>
    <!-- METISMENU SCRIPTS -->
    <script src="js/jquery.metisMenu.js"></script>
       <!-- CUSTOM SCRIPTS -->
    <script src="js/custom1.js"></script>

    
</body>
</html>
