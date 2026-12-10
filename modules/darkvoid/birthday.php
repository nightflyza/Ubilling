<?php

$result = '';

if ($darkVoidContext['ubConfig']->getAlterParam('BIRTHDAY_REMINDER')) {
    if (cfr('EMPLOYEEDIR')) {
        $todayBirthdays = em_EmployeeGetTodayBirthdays();
        if (!empty($todayBirthdays)) {
            $birthdayList = '';
            $birthdayArr=array();
            foreach ($todayBirthdays as $eachId => $eachData) {
                $birthdayArr[]=$eachData['name'];
            }
            $birthdayList=implode(', ', $birthdayArr);
            $result .= wf_Link('?module=employee', wf_img('skins/cake32.png', __('Birthday') . ' ' . __('today') . ': ' . $birthdayList));
        }
    }
}

return ($result);
