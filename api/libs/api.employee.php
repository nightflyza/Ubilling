<?php

/*
 * Employee management API
 */

/**
 * Parses employee birthdate YYYY-MM-DD into year/month/day parts
 *
 * @param string $birthdate
 *
 * @return array
 */
function em_ParseBirthdate($birthdate) {
    $result = array();
    if (!empty($birthdate) and $birthdate != '0000-00-00') {
        $parts = explode('-', $birthdate);
        if (sizeof($parts) == 3) {
            $result['year'] = (int) $parts[0];
            $result['month'] = (int) $parts[1];
            $result['day'] = (int) $parts[2];
        }
    }
    return ($result);
}

/**
 * Checks is birth year unknown (sentinel year)
 *
 * @param string $birthdate
 *
 * @return bool
 */
function em_isBirthYearUnknown($birthdate) {
    $result = false;
    $parsed = em_ParseBirthdate($birthdate);
    if (!empty($parsed)) {
        if ($parsed['year'] == em_GetBirthdateUnknownYear()) {
            $result = true;
        }
    }
    return ($result);
}

/**
 * Assembles birthdate from day/month/year parts.
 * Unknown year (1488) is stored as sentinel year. Empty day or month means no birthdate.
 *
 * @param string|int $day
 * @param string|int $month
 * @param string|int $year
 *
 * @return string
 */
function em_AssembleBirthdate($day, $month, $year = '') {
    $result = '0000-00-00';
    $day = ubRouting::filters($day, 'int');
    $month = ubRouting::filters($month, 'int');
    $year = ubRouting::filters($year, 'int');
    $unknownYear = em_GetBirthdateUnknownYear();

    if (!empty($day) and !empty($month)) {
        if (empty($year) or $year == $unknownYear) {
            $year = $unknownYear;
        }
        $day = (int) $day;
        $month = (int) $month;
        $year = (int) $year;
        if (checkdate($month, $day, $year)) {
            $result = $year . '-' . sprintf('%02d', $month) . '-' . sprintf('%02d', $day);
        }
    }
    return ($result);
}

/**
 * Returns birthdate day/month/year form controls
 *
 * @param string $dayName
 * @param string $monthName
 * @param string $yearName
 * @param string $presetDate
 *
 * @return string
 */
function em_BirthdateControls($dayName, $monthName, $yearName, $presetDate = '') {
    $selectedDay = '';
    $selectedMonth = '';
    $selectedYear = em_GetBirthdateUnknownYear();
    $parsed = em_ParseBirthdate($presetDate);
    if (!empty($parsed)) {
        $selectedDay = sprintf('%02d', $parsed['day']);
        $selectedMonth = sprintf('%02d', $parsed['month']);
        if (em_isBirthYearUnknown($presetDate)) {
            $selectedYear = em_GetBirthdateUnknownYear();
        } else {
            $selectedYear = $parsed['year'];
        }
    }

    $days = array('' => '-');
    for ($i = 1; $i <= 31; $i++) {
        $dayKey = sprintf('%02d', $i);
        $days[$dayKey] = $dayKey;
    }

    $months = array('' => '-');
    $allMonths = months_array_localized();
    if (!empty($allMonths)) {
        foreach ($allMonths as $monthNum => $monthNameLabel) {
            $months[$monthNum] = $monthNameLabel;
        }
    }

    $years = array();
    $years[em_GetBirthdateUnknownYear()] = '-';
    $curYear = (int) curyear();
    $minYear = $curYear - 100;
    for ($y = $curYear; $y >= $minYear; $y--) {
        $years[$y] = $y;
    }

    $result = wf_Selector($dayName, $days, __('Day'), $selectedDay, false);
    $result .= wf_Selector($monthName, $months, __('Month'), $selectedMonth, false);
    $result .= wf_Selector($yearName, $years, __('Year'), $selectedYear, false);
    $result .= ' ' . __('Birth date');
    return ($result);
}

/**
 * Returns tag id selector
 * 
 * @param string $name
 * @param string $label
 * @return string
 */
function em_TagSelector($name, $label = '', $selected = '', $br = false) {
    $alltypes = stg_get_alltagnames();
    $allltags = array('NULL' => '-');
    if (!empty($alltypes)) {
        foreach ($alltypes as $io => $eachtype) {
            $allltags[$io] = $eachtype . " (" . $io . ")";
        }
    }

    $result = wf_Selector($name, $allltags, $label, $selected, $br);
    return ($result);
}

/**
 * Renders employee list with required controls and creation form
 * 
 * @return void
 */
function em_EmployeeRenderList() {
    $result = '';
    $allEmployee = em_EmployeeGetAllData();
    $allTagNames = stg_get_alltagnames();
    $messages = new UbillingMessageHelper();
    $todayBirthdays = em_EmployeeGetTodayBirthdays($allEmployee);
    $totalCounter=0;
    $activeCounter=0;

    if (!empty($allEmployee)) {
        $cells = wf_TableCell(__('ID'));
        $cells .= wf_TableCell(__('Real Name'));
        $cells .= wf_TableCell(__('Active'));
        $cells .= wf_TableCell(__('Appointment'));
        $cells .= wf_TableCell(__('Mobile'));
        $cells .= wf_TableCell(__('Chat ID') . ' ' . __('Telegram'));
        $cells .= wf_TableCell(__('Administrator'));
        $cells .= wf_TableCell(__('Tag'));
        $cells .= wf_TableCell(__('Monthly top up limit'));
        $cells .= wf_TableCell(__('Actions'));
        $rows = wf_TableRow($cells, 'row1');

        foreach ($allEmployee as $io => $eachemployee) {
            $totalCounter++;
            if ($eachemployee['active']) {
                $activeCounter++;
            }
            $cakeTag = '';
            if (isset($todayBirthdays[$eachemployee['id']])) {
                $age = $todayBirthdays[$eachemployee['id']]['age'];
                $cake = ' 🎂 ';
                if ($age !== false and $age !== '' and $age !== null) {
                    $cakeTag = wf_tag('span', false, '', 'title="' . $age . ' ' . __('years') . '"') . $cake . wf_tag('span', true);
                } else {
                    $cakeTag = wf_tag('span', false, '', 'title="' . __('Birthday') . '"') . $cake . wf_tag('span', true);
                }
            }
            $cells = wf_TableCell($eachemployee['id']);
            $cells .= wf_TableCell($eachemployee['name'] . $cakeTag);
            $cells .= wf_TableCell(web_bool_led($eachemployee['active']), '', '', 'sorttable_customkey="' . $eachemployee['active'] . '"');
            $cells .= wf_TableCell($eachemployee['appointment']);
            $cells .= wf_TableCell($eachemployee['mobile']);
            $cells .= wf_TableCell($eachemployee['telegram']);
            $admlogin = $eachemployee['admlogin'];
            if (!empty($admlogin)) {
                if (file_exists(USERS_PATH . $admlogin)) {
                    $admlogin = wf_Link('?module=permissions&edit=' . $admlogin, web_profile_icon() . ' ' . $admlogin, false);
                }
            }
            $cells .= wf_TableCell($admlogin);
            $employeeTagId = $eachemployee['tagid'];
            $employeeTagName = (!empty($employeeTagId)) ? $allTagNames[$employeeTagId] : '';
            $employeeTagLabel = (!empty($employeeTagName)) ? $employeeTagName . ' (' . $employeeTagId . ')' : '';
            $cells .= wf_TableCell($employeeTagLabel);
            $cells .= wf_TableCell($eachemployee['amountLimit']);
            $urlDelete = '?module=employee&deleteemployee=' . $eachemployee['id'];
            $urlEdit = '?module=employee&editemployee=' . $eachemployee['id'];
            $urlCancel = '?module=employee';

            $actions = wf_ConfirmDialog($urlDelete, web_delete_icon(), $messages->getDeleteAlert(), '', $urlCancel, __('Delete') . '?');
            $actions .= wf_Link($urlEdit, web_edit_icon());
            $cells .= wf_TableCell($actions);
            $rows .= wf_TableRow($cells, 'row5');
        }
        //existing employee list
        $result = wf_TableBody($rows, '100%', '0', 'sortable');
        $result.=wf_tag('b').__('Total').' / '.__('Active').': '.wf_tag('b',true).$totalCounter.'/'.$activeCounter;
    } else {
        $result .= $messages->getStyledMessage(__('Nothing to show'), 'warning');
    }


    $creationLink = wf_modalAuto(wf_img_sized('skins/add_icon.png', __('Create new employee')), __('Create new employee'), em_EmployeeCreateForm());
    show_window(__('Employee') . ' ' . $creationLink, $result);
}

/**
 * Renders employee creation form
 * 
 * @return string
 */
function em_EmployeeCreateForm() {
    $result = '';
    $inputs = wf_HiddenInput('addemployee', 'true');
    $inputs .= wf_TextInput('employeename', 'Employee real name', '', true, 25);
    $inputs .= wf_TextInput('employeejob', 'Appointment', '', true, 15);
    $inputs .= wf_TextInput('employeemobile', 'Mobile', '', true, 15, 'mobile');
    $inputs .= wf_TextInput('employeetelegram', 'Chat ID', '', true, 15, 'sigint');
    $inputs .= wf_TextInput('employeeadmlogin', 'Administrator', '', true, 15);
    $inputs .= em_TagSelector('editadtagid', __('Tag'));
    $inputs .= wf_delimiter(0);
    $inputs .= wf_TextInput('amountLimit', 'Monthly top up limit', '', true, 5, 'finance');
    $inputs .= em_BirthdateControls('birthdateday', 'birthdatemonth', 'birthdateyear');
    $inputs .= wf_delimiter(1);
    $inputs .= wf_Submit(__('Create new employee'));

    $result .= wf_Form('', 'POST', $inputs, 'glamour');
    return ($result);
}

/**
 * Saves changes in existing employee
 * 
 * @param int $editemployee
 * 
 * @return void
 */
function em_EmployeeSave($editemployee) {
    $editemployee = ubRouting::filters($editemployee, 'int');
    if (ubRouting::checkPost('editname')) {
        $employeeDb = new NyanORM('employee');
        $actFlag = (ubRouting::checkPost('editactive')) ? 1 : 0;
        $amountLim = (ubRouting::checkPost('amountLimit')) ? ubRouting::post('amountLimit') : 0;
        $birthdate = em_AssembleBirthdate(ubRouting::post('editbirthdateday'), ubRouting::post('editbirthdatemonth'), ubRouting::post('editbirthdateyear'));
        $employeeDb->data('name', ubRouting::post('editname', 'mres'));
        $employeeDb->data('appointment', ubRouting::post('editappointment', 'mres'));
        $employeeDb->data('mobile', ubRouting::post('editmobile', 'mres'));
        $employeeDb->data('telegram', ubRouting::post('edittelegram', 'mres'));
        $employeeDb->data('admlogin', ubRouting::post('editadmlogin', 'mres'));
        $employeeDb->data('tagid', ubRouting::post('editadtagid', 'int'));
        $employeeDb->data('amountLimit', $amountLim);
        $employeeDb->data('active', $actFlag);
        $employeeDb->data('birthdate', $birthdate);
        $employeeDb->where('id', '=', $editemployee);
        $employeeDb->save();

        em_FlushEmployeeCache();

        log_register('EMPLOYEE CHANGE [' . $editemployee . ']');
    }
}

/**
 * Returns array with birthday today as employeeid=>[name,age,admlogin]
 * 
 * @param array $allEmployeeData
 *
 * @return array
 */
function em_EmployeeGetTodayBirthdays($allEmployeeData = array()) {
    $result = array();
    $curdate = curdate();
    $curParts = em_ParseBirthdate($curdate);
    $allData = array();
    if (empty($allEmployeeData)) {
        $employeeDb = new NyanORM('employee');
        $employeeDb->where('birthdate', '!=', '0000-00-00');
        $allData = $employeeDb->getAll();
    } else {
        foreach ($allEmployeeData as $eachId => $eachData) {
            if (!empty($eachData['birthdate']) and $eachData['birthdate'] != '0000-00-00') {
                $allData[$eachId] = $eachData;
            }
        }
    }

    if (!empty($allData) and !empty($curParts)) {
        foreach ($allData as $each) {
            $birthParts = em_ParseBirthdate($each['birthdate']);
            if (!empty($birthParts)) {
                if ($birthParts['month'] == $curParts['month'] and $birthParts['day'] == $curParts['day']) {
                    $age = false;
                    if (!em_isBirthYearUnknown($each['birthdate'])) {
                        $age = $curParts['year'] - $birthParts['year'];
                    }
                    $result[$each['id']]['name'] = $each['name'];
                    $result[$each['id']]['age'] = $age;
                    $result[$each['id']]['admlogin'] = $each['admlogin'];
                }
            }
        }
    }
    return ($result);
}

/**
 * Renders employee editing form
 * 
 * @param int $editemployee
 * 
 * @return string
 */
function em_employeeEditForm($editemployee) {
    $result = '';
    $editemployee = ubRouting::filters($editemployee, 'int');
    $employeedata = em_EmployeeGetData($editemployee);
    if (!empty($employeedata)) {
        $actflag = ($employeedata['active']) ? true : false;

        $editinputs = wf_TextInput('editname', 'Real Name', $employeedata['name'], true, 20);
        $editinputs .= wf_TextInput('editappointment', 'Appointment', $employeedata['appointment'], true, 20);
        $editinputs .= wf_TextInput('editmobile', __('Mobile'), $employeedata['mobile'], true, 20);
        $editinputs .= wf_TextInput('edittelegram', __('Chat ID') . ' ' . __('Telegram'), $employeedata['telegram'], true, 20, 'sigint');
        $editinputs .= wf_TextInput('editadmlogin', __('Administrator'), $employeedata['admlogin'], true, 20);
        $editinputs .= em_TagSelector('editadtagid', __('Tag'), $employeedata['tagid'], true);
        $editinputs .= wf_TextInput('amountLimit', __('Monthly top up limit'), $employeedata['amountLimit'], true, 20, 'finance');
        $curBirthDate = ($employeedata['birthdate'] != '0000-00-00') ? $employeedata['birthdate'] : '';
        $editinputs .= em_BirthdateControls('editbirthdateday', 'editbirthdatemonth', 'editbirthdateyear', $curBirthDate) . wf_delimiter(0);
        $editinputs .= wf_CheckInput('editactive', 'Active', true, $actflag);
        $editinputs .= wf_delimiter(0);
        $editinputs .= wf_Submit('Save');
        $result .= wf_Form('', 'POST', $editinputs, 'glamour');
    }

    return ($result);
}

/**
 * Creates new employee in database
 * 
 * @param string $name
 * @param string $job
 * @param string $mobile
 * @param string $telegram
 * @param string $admlogin
 * @param string $tagid
 * @param string $amountLimit
 * @param string $birthdate
 * 
 * @return void
 */
function em_EmployeeAdd($name, $job, $mobile = '', $telegram = '', $admlogin = '', $tagid = '', $amountLimit = '', $birthdate = '') {
    $name = ubRouting::filters(trim($name), 'mres');
    $job = ubRouting::filters(trim($job), 'mres');
    $mobile = ubRouting::filters($mobile, 'mres');
    $telegram = ubRouting::filters($telegram, 'mres');
    $admlogin = ubRouting::filters($admlogin, 'mres');
    $tagid = ubRouting::filters($tagid, 'mres');
    $amountLimit = (empty($amountLimit)) ? 0 : $amountLimit;
    $birthdate = (empty($birthdate)) ? '0000-00-00' : ubRouting::filters($birthdate, 'mres');
    if (!zb_checkDate($birthdate)) {
        $birthdate = '0000-00-00';
    }

    $employeeDb = new NyanORM('employee');
    $employeeDb->data('name', $name);
    $employeeDb->data('appointment', $job);
    $employeeDb->data('mobile', $mobile);
    $employeeDb->data('telegram', $telegram);
    $employeeDb->data('admlogin', $admlogin);
    $employeeDb->data('active', '1');
    $employeeDb->data('tagid', $tagid);
    $employeeDb->data('amountLimit', $amountLimit);
    $employeeDb->data('birthdate', $birthdate);
    $employeeDb->create();
    $employee_id = $employeeDb->getLastId();

    em_FlushEmployeeCache();

    log_register('EMPLOYEE ADD [' . $employee_id . ']`' . $name . '` JOB `' . $job . '`');
}

/**
 * Deletes existing employee from database
 * 
 * @param int $id
 * 
 * @return void
 */
function em_EmployeeDelete($id) {
    $id = ubRouting::filters($id, 'int');
    $employeeDb = new NyanORM('employee');
    $employeeDb->where('id', '=', $id);
    $employeeDb->delete();

    em_FlushEmployeeCache();

    log_register('EMPLOYEE DEL [' . $id . ']');
}

/**
 * Returns employee name from database by its ID
 * 
 * @param int $id
 * 
 * @return string
 */
function em_EmployeeGetName($id) {
    $result = '';
    $id = ubRouting::filters($id, 'int');
    $employeeDb = new NyanORM('employee');
    $employeeDb->where('id', '=', $id);
    $rawResult = $employeeDb->getAll();
    if (!empty($rawResult)) {
        $result = $rawResult[0]['name'];
    }
    return ($result);
}

/**
 * Returns employee data array by its ID
 * 
 * @param int $id
 * 
 * @return array
 */
function em_EmployeeGetData($id) {
    $result = array();
    $id = ubRouting::filters($id, 'int');
    $employeeDb = new NyanORM('employee');
    $employeeDb->where('id', '=', $id);
    $rawResult = $employeeDb->getAll();
    if (!empty($rawResult)) {
        $result = $rawResult[0];
    }
    return ($result);
}

/**
 * Returns array of all existing employees as id=>name
 * 
 * @return array
 */
function em_EmployeeGetAll() {
    $result = array();
    $employeeDb = new NyanORM('employee');
    $rawResult = $employeeDb->getAll();
    if (!empty($rawResult)) {
        foreach ($rawResult as $io => $each) {
            $result[$each['id']] = $each['name'];
        }
    }
    return ($result);
}

/**
 * Returns array of all existing employees as id=>employeeData
 * 
 * @return array
 */
function em_EmployeeGetAllData() {
    $result = array();
    $employeeDb = new NyanORM('employee');
    $rawResult = $employeeDb->getAll();
    if (!empty($rawResult)) {
        foreach ($rawResult as $io => $each) {
            $result[$each['id']] = $each;
        }
    }
    return ($result);
}

/**
 * Returns array of active employees as id=>name
 * 
 * @return array
 */
function em_EmployeeGetActive() {
    $result = array();
    $employeeDb = new NyanORM('employee');
    $employeeDb->where('active', '=', '1');
    $rawResult = $employeeDb->getAll();
    if (!empty($rawResult)) {
        foreach ($rawResult as $io => $each) {
            $result[$each['id']] = $each['name'];
        }
    }
    return ($result);
}

/**
 * Flushes employee related cache keys
 *
 * @return void
 */
function em_FlushEmployeeCache() {
    $cache = new UbillingCache();
    $cache->delete('EMPLOYEE_ALL');
    $cache->delete('EMPLOYEE_ACTIVE');
    $cache->delete('EMPLOYEE_LOGINS');
    $cache->delete('EMPLOYEE_MAP');
}

/**
 * Returns array of cached all employees as id=>name
 *
 * @return array
 */
function em_EmployeeGetAllCached() {
    $cacheTimeout = 86400;
    $cacheKey = 'EMPLOYEE_ALL';
    $cache = new UbillingCache();
    $result = array();
    $result = $cache->get($cacheKey, $cacheTimeout);
    if (empty($result)) {
        $result = em_EmployeeGetAll();
        $cache->set($cacheKey, $result, $cacheTimeout);
    }

    return ($result);
}

/**
 * Returns array of cached active employees as id=>name
 * 
 * @return array
 */
function em_EmployeeGetActiveCached() {
    $cacheTimeout=86400;
    $cacheKey='EMPLOYEE_ACTIVE';
    $cache=new UbillingCache();
    $result=array();
    $result=$cache->get($cacheKey,$cacheTimeout);
    if(empty($result)){
        $result=em_EmployeeGetActive();
        $cache->set($cacheKey,$result,$cacheTimeout);
    }

    return ($result);
}


/**
 * Returns array of active employees as id=>login
 * 
 * @return array
 */
function em_EmployeeGetActiveLogins() {
    $result = array();
    $employeeDb = new NyanORM('employee');
    $employeeDb->where('active', '=', '1');
    $rawResult = $employeeDb->getAll();
    if (!empty($rawResult)) {
        foreach ($rawResult as $io => $each) {
            if (!empty($each['admlogin'])) {
                $result[$each['id']] = $each['admlogin'];
            }
        }
    }
    return ($result);
}

/**
 * Returns all available admin_login=>employee name pairs
 * 
 * @return string serialized array
 */
function em_EmployeeGetAllLogins() {
    global $ubillingConfig;
    $altCfg = $ubillingConfig->getAlter();
    $namesFlag = (@$altCfg['ADMIN_NAMES']) ? true : false;
    $result = array();
    $employeeDb = new NyanORM('employee');
    $employeeDb->selectable('admlogin,name');
    $rawResult = $employeeDb->getAll();
    if (!empty($rawResult)) {
        foreach ($rawResult as $io => $each) {
            if (!empty($each['admlogin'])) {
                if ($namesFlag) {
                    $result[$each['admlogin']] = $each['name'];
                } else {
                    $result[$each['admlogin']] = $each['admlogin'];
                }
            }
        }
    }
    $result = serialize($result);
    return ($result);
}

/**
 * Returns all available admin_login=>employee name pairs from cache if available
 * 
 * @return string serialized array
 */
function em_EmployeeGetAllLoginsCached() {
    $result = '';
    $cache = new UbillingCache();
    $cacheTime = 86400;
    $result = $cache->getCallback('EMPLOYEE_LOGINS', function () {
        return (em_EmployeeGetAllLogins());
    }, $cacheTime);

    return ($result);
}

/**
 * Returns all available admin_login=>employee name pairs from cache if available
 * 
 * @return array
 */
function em_EmployeeGetAllLoginsAssocCached() {
    $result = array();
    $raw = em_EmployeeGetAllLoginsCached();
    if (!empty($raw)) {
        $result = unserialize($raw);
    }
    return ($result);
}

/**
 * Returns array of employee with some assigned tag only as id=>name
 * 
 * @param array $allEmployeeData
 * @param int $tagId
 * 
 * @return array
 */
function em_EmployeeFilterTagId($allEmployeeData, $tagId) {
    $result = array();
    if (!empty($allEmployeeData)) {
        foreach ($allEmployeeData as $io => $each) {
            if ($each['tagid'] == $tagId) {
                $result[$each['id']] = $each['name'];
            }
        }
    }
    return ($result);
}

/**
 * Returns array of employee with some appointment substring only as id=>name
 * 
 * @param array $allEmployeeData
 * @param string $appointment
 * 
 * @return array
 */
function em_EmployeeFilterAppointment($allEmployeeData, $appointment) {
    $result = array();
    if (!empty($allEmployeeData)) {
        foreach ($allEmployeeData as $io => $each) {
            if (ispos($each['appointment'], $appointment)) {
                $result[$each['id']] = $each['name'];
            }
        }
    }
    return ($result);
}

/**
 * Gets employee by administrator login
 * 
 * @param string $login logged in administrators login
 * 
 * @return int|false
 */
function em_EmployeeGetByLogin($login) {
    $result = false;
    $login = ubRouting::filters($login, 'mres');
    $employeeDb = new NyanORM('employee');
    $employeeDb->selectable('id');
    $employeeDb->where('admlogin', '=', $login);
    $rawResult = $employeeDb->getAll();
    if (!empty($rawResult)) {
        $result = $rawResult[0]['id'];
    }
    return ($result);
}

/**
 * Use cached employees list to get employee by login
 *
 * @param string $login
 * 
 * @return int|false
 */
function em_EmployeeGetByLoginFast($login) {
    $result = false;
    $login = ubRouting::filters($login, 'login');
    $cacheTimeout = 86400;
    $cacheKey = 'EMPLOYEE_MAP';
    $cache = new UbillingCache();
    $cachedData = $cache->get($cacheKey, $cacheTimeout);

    if (empty($cachedData)) {
        $cachedData = array();
        $employeeDb = new NyanORM('employee');
        $employeeDb->selectable('id,admlogin');
        $allEmployeeMap = $employeeDb->getAll();

        if (!empty($allEmployeeMap)) {
            foreach ($allEmployeeMap as $io => $each) {
                if (!empty($each['admlogin'])) {
                    $cachedData[$each['id']] = $each['admlogin'];
                }
            }
        }
        $cache->set($cacheKey, $cachedData, $cacheTimeout);
    }

    if (!empty($cachedData)) {
        foreach ($cachedData as $eachId => $eachLogin) {
            if ($eachLogin == $login) {
                $result = $eachId;
                break;
            }
        }
    }

    return ($result);
}

/**
 * Sentinel year used when only birth day and month are known
 *
 * @return int
 */
function em_GetBirthdateUnknownYear() {
    return (1488);
}