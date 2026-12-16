<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

//השדות שאפשר למפות מקובץ הגביה של הספק לטבלת החשבוניות (collection)
const COLLECTION_IMPORT_FIELDS = array("BnNumber", "doc_number", "date", "obligation", "doc_type", "payment_until",
    "client_name", "client_mobile", "client_address", "client_email");
//פרטי לקוח מהקובץ (שדה במיפוי => עמודה בטבלת clients) - נשמרים רק כשנוצר לקוח חדש לח"פ שלא קיים במערכת
const COLLECTION_IMPORT_CLIENT_FIELDS = array(
    "client_name" => "name",
    "client_mobile" => "mobile",
    "client_address" => "address",
    "client_email" => "email",
);
//תנאי התשלום של לקוח שנוצר מהקליטה: 2 = שוטף+60 (הערכים ב-assets/lists.php, החישוב ב-get_payment_until)
const COLLECTION_IMPORT_NEW_CLIENT_PAYMENT_TERM = 2;
//כמה מספרי שורות לפרט בהודעת הסיום לכל סיבת דילוג
const COLLECTION_IMPORT_MAX_LISTED = 15;

//שגיאה שמוצגת למשתמש ב-alert (הטופס של הקליטה מטפל ב-status=exception)
function collection_import_exception($reason)
{
    wp_send_json(array(
        'status' => 'exception',
        'reason' => $reason
    ));
}

function import_from_xlsx()
{
    if (!is_manager()) {
        collection_import_exception('אין לך הרשאה לקלוט קובץ גביה');
    }
    if (empty($_FILES["bills"]) || $_FILES["bills"]["size"] == 0 || !is_uploaded_file($_FILES["bills"]["tmp_name"])) {
        write_log("import_from_xlsx: empty _FILES");
        collection_import_exception('לא נמצא קובץ.');
    }
    $supplier_id = intval($_POST["supplier_id"] ?? 0);
    if ($supplier_id <= 0) {
        collection_import_exception('יש לבחור ספק.');
    }

    try {
        $sheet = collection_import_load_sheet($_FILES['bills']['tmp_name'], $_FILES['bills']['name']);
    } catch (\Throwable $e) {
        write_log('import_from_xlsx: load failed ' . $e->getMessage());
        collection_import_exception('לא ניתן לקרוא את הקובץ. יש לוודא שזה קובץ אקסל (xlsx/xls) או csv תקין.');
    }

    //formatted - הערך כפי שהוא מוצג באקסל (שומר אפסים מובילים בח"פ ובמספר חשבונית),
    //raw - הערך עצמו (תאריך אמיתי באקסל מגיע כמספר סידורי, סכום כמספר)
    $formatted_rows = $sheet->toArray(null, true, true, false);
    $raw_rows = $sheet->toArray(null, true, false, false);

    //שורות ריקות בתחילת הקובץ לא נחשבות - שורת הכותרות היא השורה המלאה הראשונה
    $header_index = null;
    foreach ($formatted_rows as $index => $row) {
        if (!collection_import_is_empty_row($row)) {
            $header_index = $index;
            break;
        }
    }
    if ($header_index === null) {
        collection_import_exception('הקובץ ריק.');
    }

    $mapping = collection_import_get_mapping($supplier_id);
    $remap = !empty($_POST["remap"]);
    if (empty($mapping) || $remap) {
        collection_import_send_mapping_request($supplier_id, $formatted_rows, $header_index, $mapping);
    }

    $BnNumber_index = array_search("BnNumber", $mapping);
    $doc_number_index = array_search("doc_number", $mapping);
    if ($BnNumber_index === false || $doc_number_index === false) {
        collection_import_exception('במיפוי העמודות של הספק חסרים ח.פ. של הלקוח או מספר חשבונית. יש לערוך את מיפוי העמודות.');
    }

    global $wpdb;
    $collection_table = $wpdb->prefix . "collection";
    $clients_table = $wpdb->prefix . "clients";

    $supplier_name = (string)$wpdb->get_var($wpdb->prepare("SELECT name FROM {$wpdb->prefix}suppliers WHERE id = %d", $supplier_id));

    $count_rows = 0;
    $count_success = 0;
    $html = "";
    //שמות הלקוחות שנוצרו בקליטה הזו (ח"פ שלא היה במערכת)
    $new_clients = array();
    //מספרי השורות כפי שהם באקסל (מ-1), לפי סיבת הדילוג
    $skipped = array(
        "exists" => array(),
        "no_BnNumber" => array(),
        "no_doc_number" => array(),
        "client_error" => array(),
        "bad_date" => array(),
        "bad_amount" => array(),
        "save_error" => array(),
    );

    foreach ($formatted_rows as $index => $formatted_row) {
        if ($index <= $header_index || collection_import_is_empty_row($formatted_row)) {
            continue;
        }
        $raw_row = $raw_rows[$index] ?? array();
        $excel_row_number = $index + 1;

        $BnNumber = collection_import_text_value($formatted_row[$BnNumber_index] ?? null);
        $doc_number = collection_import_text_value($formatted_row[$doc_number_index] ?? null);
        //שורה בלי ח"פ ובלי מספר חשבונית היא לא שורת חשבונית (שורה ריקה באמצע הטבלה עם נוסחה/0/מקף, שורת סיכום, כותרת ביניים) -
        //מדלגים עליה בלי לספור אותה ובלי לדווח
        $no_value = '/^[\s0.\-–—]*$/u';//ריק, 0, 0.00 או מקף
        if (preg_match($no_value, $BnNumber) && preg_match($no_value, $doc_number)) {
            continue;
        }
        $count_rows++;

        if ($BnNumber === '') {
            $skipped["no_BnNumber"][] = $excel_row_number;
            continue;
        }
        if ($doc_number === '') {
            $skipped["no_doc_number"][] = $excel_row_number;
            continue;
        }

        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$collection_table} WHERE supplier_id = %d AND doc_number = %s LIMIT 1",
            $supplier_id, $doc_number
        ));
        if ($exists) {
            $skipped["exists"][] = $excel_row_number;
            continue;
        }

        $client = $wpdb->get_row($wpdb->prepare(
            "SELECT id, payment_term_id FROM {$clients_table} WHERE BnNumber = %s LIMIT 1",
            $BnNumber
        ));
        //לקוח שלא קיים נוצר רק אחרי שהשורה עברה את כל הבדיקות (שורה עם תאריך/סכום שגוי לא יוצרת לקוח)
        $row_to_table = array(
            "supplier_id" => $supplier_id,
            "doc_number" => $doc_number,
            "imported_at" => date('Y-m-d H:i:s'),
        );

        //תאריך החשבונית: לא חובה במיפוי - כשלא נבחרה לו עמודה נכנס תאריך היום.
        //כשנבחרה עמודה והתאריך בשורה חסר או לא תקין - השורה מדולגת (כמו קודם)
        $date_index = array_search("date", $mapping);
        $date = $date_index === false ? current_time('Y-m-d') : collection_import_date_value($raw_row[$date_index] ?? null);
        if ($date === null) {
            $skipped["bad_date"][] = $excel_row_number;
            continue;
        }
        $row_to_table["date"] = $date;

        $obligation_index = array_search("obligation", $mapping);
        $obligation = $obligation_index === false ? null :
            collection_import_amount_value($raw_row[$obligation_index] ?? null, $formatted_row[$obligation_index] ?? null);
        if ($obligation === null) {
            $skipped["bad_amount"][] = $excel_row_number;
            continue;
        }
        $row_to_table["obligation"] = $obligation;

        $doc_type_index = array_search("doc_type", $mapping);
        if ($doc_type_index !== false) {
            $row_to_table["doc_type"] = collection_import_doc_type_value($formatted_row[$doc_type_index] ?? null);
        }

        if (empty($client)) {
            $client = collection_import_create_client($BnNumber, $mapping, $formatted_row, $supplier_name);
            if (empty($client)) {
                $skipped["client_error"][] = $excel_row_number . " (ח\"פ " . esc_html($BnNumber) . ")";
                continue;
            }
            $new_clients[] = array(
                "name" => $client->name,
                "BnNumber" => $BnNumber,
                "url" => home_url('/single/?subject=clients&action=edit&id=' . intval($client->id)),
            );
        }
        $row_to_table["client_id"] = intval($client->id);

        //לתשלום עד: מהקובץ אם יש, אחרת לפי תנאי התשלום של הלקוח (לקוח חדש מהקליטה - שוטף+60)
        $payment_until_index = array_search("payment_until", $mapping);
        $payment_until = $payment_until_index === false ? null : collection_import_date_value($raw_row[$payment_until_index] ?? null);
        $row_to_table["payment_until"] = $payment_until ?? get_payment_until($client->payment_term_id, $date);

        //wpdb->insert מכין את הערכים (גרשים ומירכאות במספר החשבונית לא שוברים את השאילתה)
        if ($wpdb->insert($collection_table, $row_to_table) === false) {
            write_log("import_from_xlsx: insert failed row {$excel_row_number} " . $wpdb->last_error);
            $skipped["save_error"][] = $excel_row_number;
            continue;
        }
        $count_success++;
        $new_row = get_data_table("collection", array(array("filter_field" => "id", "filter_value" => intval($wpdb->insert_id))));
        if (!empty($new_row)) {
            $html .= get_tr_data("collection", $new_row[0], null, array());
        }
    }

    wp_send_json([
        'status' => 'success',
        'message' => collection_import_summary($count_rows, $count_success, $skipped, $new_clients),
        'rows' => $html,
        //לקוחות שנוצרו - נפתח חלון עם קישור לכרטיס של כל אחד להשלמת הפרטים
        'new_clients' => $new_clients,
    ]);
}

function collection_import_load_sheet($tmp_file, $file_name)
{
    $extension = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
    if ($extension == "csv") {
        $reader = new Csv();
        $reader->setDelimiter(',');
        $reader->setInputEncoding('Windows-1255');
        $spreadsheet = $reader->load($tmp_file);
    } else {
        $spreadsheet = IOFactory::load($tmp_file);
    }
    return $spreadsheet->getActiveSheet();
}

function collection_import_is_empty_row($row)
{
    foreach ($row as $value) {
        if (collection_import_text_value($value) !== '') {
            return false;
        }
    }
    return true;
}

//טקסט מתא: בלי רווחים (גם רווח קשיח) ובלי פסיקים של אלפים במספר
function collection_import_text_value($value)
{
    if ($value === null) {
        return '';
    }
    $text = trim(str_replace("\xC2\xA0", ' ', (string)$value));
    if (preg_match('/^\d{1,3}(,\d{3})+$/', $text)) {
        $text = str_replace(',', '', $text);
    }
    return $text;
}

//תאריך מתא: מספר סידורי של אקסל, או טקסט dd/mm/yyyy (גם עם . או -, ושנה בשתי ספרות), או yyyy-mm-dd.
//מחזיר Y-m-d, או null אם אין תאריך תקין
function collection_import_date_value($value)
{
    if ($value === null || $value === '') {
        return null;
    }
    if (is_int($value) || is_float($value) || (is_string($value) && is_numeric(trim($value)))) {
        $serial = (float)$value;
        if ($serial < 1 || $serial > 2958465) {
            return null;
        }
        return ExcelDate::excelToDateTimeObject($serial)->format('Y-m-d');
    }

    $text = trim(str_replace('\/', '/', (string)$value));
    if (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{2}|\d{4})(\s|$)/', $text, $m)) {
        list(, $day, $month, $year) = $m;
    } elseif (preg_match('/^(\d{4})[\/.\-](\d{1,2})[\/.\-](\d{1,2})(\s|$)/', $text, $m)) {
        list(, $year, $month, $day) = $m;
    } else {
        return null;
    }
    if (strlen($year) == 2) {
        $year = '20' . $year;
    }
    if (!checkdate((int)$month, (int)$day, (int)$year)) {
        return null;
    }
    return sprintf('%04d-%02d-%02d', $year, $month, $day);
}

//סכום מתא: מספר, או טקסט עם ₪/פסיקים/רווחים. מינוס בסוף (100-) או סוגריים ((100)) = שלילי. null אם אין מספר
function collection_import_amount_value($raw, $formatted)
{
    if (is_int($raw) || is_float($raw)) {
        return round((float)$raw, 2);
    }
    $text = collection_import_text_value($raw !== null && $raw !== '' ? $raw : $formatted);
    //סימון המטבע יורד קודם (₪, ש"ח, ש״ח, ש.ח., שח, שקלים, NIS) - אחרת הנקודות של ש.ח. נשארות ליד הסכום
    $text = trim(preg_replace('/₪|ש\s*["\'״׳.]?\s*ח\s*\.?|שקל(ים)?|NIS/iu', '', $text));
    $negative = false;
    if (preg_match('/^\((.*)\)$/', $text, $m)) {
        $text = $m[1];
        $negative = true;
    }
    $text = preg_replace('/[^0-9.\-]/', '', $text);
    if (substr($text, -1) === '-') {
        $text = substr($text, 0, -1);
        $negative = true;
    }
    if (!is_numeric($text)) {
        return null;
    }
    $amount = (float)$text;
    return round($negative ? -abs($amount) : $amount, 2);
}

//חיוב/זיכוי: 1 = חיוב, 2 = זיכוי (כמו ב-doc_type בטבלת collection). מספר מהקובץ נשמר כמו שהוא
function collection_import_doc_type_value($value)
{
    $text = collection_import_text_value($value);
    if ($text === '') {
        return null;
    }
    if (is_numeric($text)) {
        return intval($text);
    }
    if (mb_strpos($text, 'זיכוי') !== false) {
        return 2;
    }
    return 1;
}

//מיפוי העמודות של הספק: [אינדקס עמודה בקובץ => שם השדה]
function collection_import_get_mapping($supplier_id)
{
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT excel_column_index, field_name FROM {$wpdb->prefix}supplier_column_mapping WHERE supplier_id = %d ORDER BY id",
        $supplier_id
    ));
    $mapping = array();
    foreach ($rows as $row) {
        if (in_array($row->field_name, COLLECTION_IMPORT_FIELDS, true)) {
            $mapping[intval($row->excel_column_index)] = $row->field_name;
        }
    }
    return $mapping;
}

//מחזיר לדפדפן את שורות הקובץ (מהשורה המלאה הראשונה) כדי לפתוח את חלון מיפוי העמודות
function collection_import_send_mapping_request($supplier_id, $rows, $header_index, $mapping)
{
    global $wpdb;
    $header = $rows[$header_index];
    $html_rows = "<tr>";
    $html_options = "<option value=''>- בחירת עמודה -</option>";
    foreach ($header as $c => $col) {
        $title = collection_import_text_value($col);
        $html_rows .= "<th>" . esc_html($title) . "</th>";
        $label = $title !== '' ? $title : "עמודה " . ($c + 1);
        $html_options .= "<option value='" . intval($c) . "'>" . esc_html($label) . "</option>";
    }
    $html_rows .= "</tr>";

    //כל שורות הקובץ (בלי שורות ריקות) - הטבלה בחלון גוללת, והכותרות נשארות למעלה
    $rows_count = 0;
    foreach ($rows as $index => $row) {
        if ($index <= $header_index || collection_import_is_empty_row($row)) {
            continue;
        }
        $html_rows .= "<tr>";
        foreach (array_keys($header) as $c) {
            $html_rows .= "<td>" . esc_html(collection_import_text_value($row[$c] ?? null)) . "</td>";
        }
        $html_rows .= "</tr>";
        $rows_count++;
    }

    wp_send_json(array(
        'status' => 'failed',
        'supplier_id' => $supplier_id,
        'supplier_name' => (string)$wpdb->get_var($wpdb->prepare("SELECT name FROM {$wpdb->prefix}suppliers WHERE id = %d", $supplier_id)),
        'excel_rows' => $html_rows,
        //כמות השורות בטבלה (בלי שורת הכותרות) - מוצגת בכותרת "כך נראה הקובץ"
        'rows_count' => $rows_count,
        'columns_options' => $html_options,
        //המיפוי הקיים (שדה => עמודה) - כדי שבעריכה הבחירות הקודמות יופיעו בחלון
        'current_mapping' => (object)array_flip($mapping),
        'msg' => 'נא ליצור מיפוי שדות לספק'
    ));
}

//לקוח חדש לח"פ שלא קיים: הפרטים מהקובץ (לפי המיפוי), תנאי תשלום שוטף+60, בלי סוכן, עם הערה להשלים פרטים.
//מחזיר את הלקוח (id, name, payment_term_id) או null אם השמירה נכשלה
function collection_import_create_client($BnNumber, $mapping, $formatted_row, $supplier_name)
{
    global $wpdb;
    $client = array(
        "BnNumber" => $BnNumber,
        "payment_term_id" => COLLECTION_IMPORT_NEW_CLIENT_PAYMENT_TERM,
    );
    foreach (COLLECTION_IMPORT_CLIENT_FIELDS as $mapping_field => $client_field) {
        $index = array_search($mapping_field, $mapping);
        if ($index === false) {
            continue;
        }
        $value = collection_import_text_value($formatted_row[$index] ?? null);
        if ($value !== '') {
            $client[$client_field] = $value;
        }
    }
    if (empty($client["name"])) {
        $client["name"] = "לקוח ח\"פ " . $BnNumber;
    }
    $client["note"] = "נוצר מקליטת קובץ גביה" . ($supplier_name !== '' ? " של הספק " . $supplier_name : "")
        . " ב-" . date('d/m/Y') . " - להשלים פרטים (סוכן)";

    if ($wpdb->insert($wpdb->prefix . "clients", $client) === false) {
        write_log("import_from_xlsx: create client failed BnNumber {$BnNumber} " . $wpdb->last_error);
        return null;
    }
    return (object)array(
        "id" => intval($wpdb->insert_id),
        "name" => $client["name"],
        "payment_term_id" => COLLECTION_IMPORT_NEW_CLIENT_PAYMENT_TERM,
    );
}

function collection_import_summary($count_rows, $count_success, $skipped, $new_clients = array())
{
    if ($count_rows == 0) {
        return "לא נמצאו בקובץ שורות של חשבוניות (מתחת לשורת הכותרות)";
    }
    $lines = array();
    if ($count_success == $count_rows) {
        $lines[] = "הקובץ נקלט בהצלחה<br>{$count_success} חשבוניות נקלטו";
    } else {
        $lines[] = "נקלטו {$count_success} חשבוניות מתוך {$count_rows} שורות";
    }

    $reasons = array(
        "exists" => "כבר קיימות במערכת",
        "no_BnNumber" => "בלי ח\"פ של לקוח",
        "client_error" => "לא נמצא לקוח עם הח\"פ ויצירת לקוח חדש נכשלה",
        "no_doc_number" => "בלי מספר חשבונית",
        "bad_date" => "תאריך חשבונית חסר או לא תקין",
        "bad_amount" => "סכום חסר או לא תקין",
        "save_error" => "שגיאה בשמירה",
    );
    foreach ($reasons as $key => $label) {
        $rows = $skipped[$key];
        if (empty($rows)) {
            continue;
        }
        $listed = array_slice($rows, 0, COLLECTION_IMPORT_MAX_LISTED);
        $more = count($rows) > count($listed) ? " ועוד " . (count($rows) - count($listed)) : "";
        $lines[] = "{$label}: " . count($rows) . " (שורות " . implode(", ", $listed) . $more . ")";
    }
    if (!empty($new_clients)) {
        $lines[] = "נוצרו " . count($new_clients) . " לקוחות חדשים - יש להשלים להם פרטים";
    }
    return implode("<br>", $lines);
}

add_action('wp_ajax_save_list_data', 'save_list_data');
function save_list_data(){
    if (!is_manager()) {
        collection_import_exception('אין לך הרשאה לשמור מיפוי עמודות');
    }
    $supplier_id = intval($_POST["supplier_id"] ?? 0);
    if ($supplier_id <= 0 || empty($_POST['field_name']) || !is_array($_POST['field_name'])) {
        collection_import_exception('חסרים פרטים לשמירת מיפוי העמודות');
    }

    global $wpdb;
    $table = $wpdb->prefix . "supplier_column_mapping";
    //המיפוי החדש מחליף את הקודם (גם בעריכה) - בלי כפילויות לאותו שדה
    $wpdb->delete($table, array("supplier_id" => $supplier_id), array("%d"));
    foreach ($_POST['field_name'] as $field_name => $column_index) {
        if (!in_array($field_name, COLLECTION_IMPORT_FIELDS, true) || $column_index === null || $column_index === '' || intval($column_index) < 0) {
            continue;
        }
        $wpdb->insert($table, array(
            "supplier_id" => $supplier_id,
            "field_name" => $field_name,
            "excel_column_index" => intval($column_index),
        ), array("%d", "%s", "%d"));
    }

    wp_send_json([
        'status' => 'success',
        'message' => 'נשמרו השדות לספק'
    ]);
}
//שדות המיפוי בחלון: כרטיס לכל שדה - למעלה בוחרים עמודה מהקובץ, ומתחת (באותה מסגרת) השדה במערכת שהיא נכנסת אליו.
//$fields: [שם השדה במיפוי => [כותרת, חובה?, (לא חובה) מה נכנס כשלא בוחרים עמודה]]
function collection_import_mapping_table($fields)
{
    ?>
    <div class="column-mapping-cards">
        <div class="mapping-legend">
            <span>העמודה בקובץ של הספק</span>
            <span>תיכנס במערכת לשדה</span>
        </div>
        <?php foreach ($fields as $field_name => $field) { ?>
            <div class="mapping-card">
                <select name="field_name[<?= esc_attr($field_name) ?>]" data-label="<?= esc_attr($field[0]) ?>" <?= $field[1] ? 'required' : '' ?>></select>
                <div class="mapping-target"><span class="mapping-arrow">&#x2B07;</span> <?= esc_html($field[0]) ?><?= $field[1] ? ' <span class="required-star">*</span>' : '' ?></div>
                <?php if (!empty($field[2])) { ?>
                    <div class="mapping-default"><?= esc_html($field[2]) ?></div>
                <?php } ?>
            </div>
        <?php } ?>
    </div>
    <?php
}

function supplier_column_mapping_modal(){
    ?>
    <form class="modal fade site_form" id="supplier_column_mapping_modal" data-success="import_from_xlsx"  tabindex='-1' role="dialog">
        <input type="hidden" name="form_func" value="save_list_data">
        <input type="hidden" name="supplier_id" value="">
        <input type="hidden" name="table_name" value="supplier_column_mapping">
        <div class="modal-dialog modal-xl" role="document">

            <div class="modal-content">
                <div class="modal-header flex-display">
                    <h3 class="modal-title grow">התאמת עמודות - קובץ גביה של <span class="supplier-name"></span></h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" data-dismiss="modal" aria-label="סגור">
                    </button>
                </div>
                <div class="modal-body column-mapping-body">
                    <p class="mapping-intro">
                        הקובץ של כל ספק בנוי אחרת. כאן בוחרים באיזו עמודה בקובץ נמצא כל פרט.
                        הבחירות נשמרות לספק ויופיעו מוכנות בקליטה הבאה - רק לוודא שהן נכונות וללחוץ "שמירה וקליטת הקובץ".
                        בטבלה שבתחתית החלון מוצג כל הקובץ, והעמודה שבוחרים נצבעת בה.
                    </p>

                    <div class="mapping-section">
                        <h4><span class="mapping-step">1</span>פרטי החשבונית <span class="mapping-hint">השדות המסומנים ב-<span class="required-star">*</span> הם חובה.</span></h4>
                        <?php collection_import_mapping_table(array(
                            "BnNumber" => array('ח"פ של הלקוח', true),
                            "doc_number" => array("מספר חשבונית", true),
                            "date" => array("תאריך החשבונית", false, "בלי בחירה - תאריך היום"),
                            "obligation" => array("סכום", true),
                            "doc_type" => array("חיוב / זיכוי", false),
                            "payment_until" => array("לתשלום עד", false),
                        )); ?>
                    </div>

                    <div class="mapping-section">
                        <h4><span class="mapping-step">2</span>פרטי לקוח <span class="mapping-optional">(לא חובה)</span></h4>
                        <p class="mapping-hint">כשהח"פ בקובץ לא קיים במערכת, נפתח לקוח חדש עם הפרטים האלה. מה שלא בוחרים - ימולא אחר כך בכרטיס הלקוח.</p>
                        <?php collection_import_mapping_table(array(
                            "client_name" => array("שם הלקוח", false),
                            "client_mobile" => array("נייד", false),
                            "client_address" => array("כתובת", false),
                            "client_email" => array('דוא"ל', false),
                        )); ?>
                    </div>

                    <div class="mapping-section">
                        <h4><span class="mapping-step">3</span>כך נראה הקובץ <span class="mapping-optional excel-rows-count"></span></h4>
                        <div class="excel-table-container">
                            <table class="excel-rows">
                            </table>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="ok background-gold bold font-18">שמירה וקליטת הקובץ</button>
                    <button type="button" class="background-white gold" data-bs-dismiss="modal">ביטול</button>
                </div>
            </div>
        </div>
    </form>

    <!-- אחרי קליטה שיצרה לקוחות חדשים: סיכום הקליטה ורשימת הלקוחות עם קישור לכרטיס (נפתח בלשונית חדשה) -->
    <div class="modal fade" id="collection_new_clients_modal" tabindex='-1' role="dialog">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header flex-display">
                    <h3 class="modal-title grow">נוספו לקוחות חדשים</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" data-dismiss="modal" aria-label="סגור">
                    </button>
                </div>
                <div class="modal-body padding-30 flex-display direction-column font-15">
                    <div class="import-summary margin-after-10"></div>
                    <span class="bold margin-after-10">הלקוחות נפתחו בתנאי תשלום שוטף+60 ובלי סוכן. לחיצה על לקוח פותחת את הכרטיס שלו להשלמת הפרטים:</span>
                    <ul class="new-clients-list"></ul>
                </div>
                <div class="modal-footer">
                    <button type="button" class="background-white gold" data-bs-dismiss="modal">סגירה</button>
                </div>
            </div>
        </div>
    </div>
    <?php
}
?>
