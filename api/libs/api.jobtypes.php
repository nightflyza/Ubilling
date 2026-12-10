<?php

/*
 * Job types management API
 */

/**
 * Renders existing job type editing form
 * 
 * @param int $editjobId
 * 
 * @return string
 */
function jt_JobTypeEditForm($editjobId) {
    $result = '';
    $editjobId = ubRouting::filters($editjobId, 'int');
    $jobdata = jt_JobTypeGetName($editjobId);
    $jobcolor = jt_JobTypeGetColor($editjobId);
    $jobinputs = wf_TextInput('editjobtype', 'Job type', $jobdata, true, 20);
    $jobinputs .= wf_ColPicker('editjobcolor', __('Color'), $jobcolor, true, 10);
    $jobinputs .= wf_Submit('Save');
    $result .= wf_Form('', 'POST', $jobinputs, 'glamour');
    return ($result);
}

/**
 * Saves changes in existing job type
 * 
 * @param int $editjobId
 * 
 * @return void
 */
function jt_JobTypeSave($editjobId) {
    if (ubRouting::checkPost('editjobtype')) {
        $jobTypesDb = new NyanORM('jobtypes');
        $jobTypesDb->data('jobname', ubRouting::post('editjobtype', 'mres'));
        $jobTypesDb->data('jobcolor', ubRouting::post('editjobcolor', 'mres'));
        $jobTypesDb->where('id', '=', $editjobId);
        $jobTypesDb->save();

        jt_FlushJobtypesCache();

        log_register('JOBTYPE CHANGE [' . $editjobId . '] `' . ubRouting::post('editjobtype') . '`');
    }
}

/**
 * Renders jobtypes edit/creation/deletion form and list
 * 
 * @return void
 */
function jt_JobTypeRenderList() {
    $result = '';
    $messages = new UbillingMessageHelper();
    $allJobTypes = jt_JobTypeGetAllDataCached();

    if (!empty($allJobTypes)) {
        $cells = wf_TableCell(__('ID'));
        $cells .= wf_TableCell(__('Job type'));
        $cells .= wf_TableCell(__('Color'));
        $cells .= wf_TableCell(__('Actions'));
        $rows = wf_TableRow($cells, 'row1');
        foreach ($allJobTypes as $ion => $eachjob) {
            $cells = wf_TableCell($eachjob['id']);
            $cells .= wf_TableCell($eachjob['jobname']);
            $jobColor = (!empty($eachjob['jobcolor'])) ? wf_tag('font', false, '', 'color="' . $eachjob['jobcolor'] . '"') . $eachjob['jobcolor'] . wf_tag('font', true) : '';
            $cells .= wf_TableCell($jobColor);

            $urlDelete = '?module=employee&deletejob=' . $eachjob['id'];
            $urlEdit = '?module=employee&editjob=' . $eachjob['id'];
            $urlCancel = '?module=employee';

            $actionlinks = wf_ConfirmDialog($urlDelete, web_delete_icon(), $messages->getDeleteAlert(), '', $urlCancel, __('Delete') . '?');
            $actionlinks .= wf_Link($urlEdit, web_edit_icon());

            $cells .= wf_TableCell($actionlinks);
            $rows .= wf_TableRow($cells, 'row5');
        }
        $result .= wf_TableBody($rows, '100%', '0', 'sortable');
    } else {
        $result .= $messages->getStyledMessage(__('Nothing to show'), 'warning');
    }


    $createJtLabel = __('Create') . ' ' . __('Job type');
    $creationLink = wf_modalAuto(wf_img_sized('skins/add_icon.png', $createJtLabel), $createJtLabel, jt_JobTypeCreateForm());
    show_window(__('Job types') . ' ' . $creationLink, $result);
}

/**
 * Returns new job type creation form
 * 
 * @return string
 */
function jt_JobTypeCreateForm() {
    $result = '';
    $inputs = wf_HiddenInput('addjobtype', 'true');
    $inputs .= wf_TextInput('newjobtype', __('Job type'), '', true, 30);
    $inputs .= wf_ColPicker('newjobcolor', __('Color'), '', true, 8);
    $inputs .= wf_Submit(__('Create'));

    $result .= wf_Form('', 'POST', $inputs, 'glamour');

    return ($result);
}

/**
 * Creates new jobtype in database
 * 
 * @param string $jobtype
 * @param string $jobcolor
 * 
 * @return void
 */
function jt_JobTypeAdd($jobtype, $jobcolor) {
    $jobtype = ubRouting::filters($jobtype,'safe');
    $jobcolor = ubRouting::filters($jobcolor,'mres');
    $jobtype = trim($jobtype);
    $jobcolor = ubRouting::filters($jobcolor,'mres');

    $jobTypesDb = new NyanORM('jobtypes');
    $jobTypesDb->data('jobname', $jobtype);
    $jobTypesDb->data('jobcolor', $jobcolor);
    $jobTypesDb->create();

    jt_FlushJobtypesCache();

    log_register('JOBTYPE ADD `' . $jobtype . '`');
}

/**
 * Deletes existing job type from database
 * 
 * @param int $id
 * 
 * @return void
 */
function jt_JobTypeDelete($id) {
    $id = ubRouting::filters($id, 'int');
    $jobTypesDb = new NyanORM('jobtypes');
    $jobTypesDb->where('id', '=', $id);
    $jobTypesDb->delete();
    
    jt_FlushJobtypesCache();

    log_register('JOBTYPE DEL [' . $id . ']');
}

/**
 * Returns jobtype name by its ID
 * 
 * @param int $id
 * 
 * @return string
 */
function jt_JobTypeGetName($id) {
    $result='';
    $id=ubRouting::filters($id, 'int');
    $jobTypesDb = new NyanORM('jobtypes');
    $jobTypesDb->where('id', '=', $id);
    $rawResult=$jobTypesDb->getAll();
    if(!empty($rawResult)){
        $result=$rawResult[0]['jobname'];
    }
    return ($result);
}

/**
 * Returns jobtype color by its ID
 * 
 * @param int $id
 * 
 * @return string
 */
function jt_JobTypeGetColor($id) {
    $result='';
    $id=ubRouting::filters($id, 'int');
    $jobTypesDb = new NyanORM('jobtypes');
    $jobTypesDb->where('id', '=', $id);
    $rawResult=$jobTypesDb->getAll();
    if(!empty($rawResult)){
        $result=$rawResult[0]['jobcolor'];
    }
    return ($result);
}

/**
 * Returns array of available jobtypes as id=>name
 * 
 * @return array
 */
function jt_JobTypeGetAll() {
    $result=array();
    $jobTypesDb = new NyanORM('jobtypes');
    $rawResult=$jobTypesDb->getAll();
    if(!empty($rawResult)){
        foreach($rawResult as $io => $each){
            $result[$each['id']] = $each['jobname'];
        }
    }
    
    return ($result);
}

/**
 * Flushes jobtypes related cache keys
 *
 * @return void
 */
function jt_FlushJobtypesCache() {
    $cache = new UbillingCache();
    $cache->delete('JOBTYPES');
    $cache->delete('JOBTYPES_COLORS');
    $cache->delete('JOBTYPES_DATA');
}

/**
 * Returns array of cached available jobtypes as id=>name
 * 
 * @return array
 */
function jt_JobTypeGetAllCached() {
    $cacheTimeout=86400;
    $cacheKey='JOBTYPES';
    $cache=new UbillingCache();
    $result=array();
    $result=$cache->get($cacheKey,$cacheTimeout);
    if(empty($result)){
        $result=jt_JobTypeGetAll();
        $cache->set($cacheKey,$result,$cacheTimeout);
    }
    return ($result);
}

/**
 * Returns array of available jobtype colors as id=>color
 * 
 * @return array
 */
function jt_JobTypeGetAllColors() {
    $result=array();
    $jobTypesDb = new NyanORM('jobtypes');
    $rawResult=$jobTypesDb->getAll();
    if(!empty($rawResult)){
        foreach($rawResult as $io => $each){
            $color = (!empty($each['jobcolor'])) ? $each['jobcolor'] : '';
            $result[$each['id']] = $color;
        }   
    }
    return ($result);
}

/**
 * Returns cached array of available jobtype colors as id=>color
 * 
 * @return array
 */
function jt_JobTypeGetAllColorsCached() {
    $cacheTimeout=3600;
    $cacheKey='JOBTYPES_COLORS';
    $cache=new UbillingCache();
    $result=array();
    $result=$cache->get($cacheKey,$cacheTimeout);
    if(empty($result)){
        $result=jt_JobTypeGetAllColors();
        $cache->set($cacheKey,$result,$cacheTimeout);
    }
    return ($result);
}

/**
 * Returns array of all jobtypes data as id=>jobtype data
 * 
 * @return array
 */
function jt_JobTypeGetAllData() {
    $result=array();
    $jobTypesDb = new NyanORM('jobtypes');
    $rawResult=$jobTypesDb->getAll();
    if(!empty($rawResult)){
        foreach($rawResult as $io => $each){
            $result[$each['id']] = $each;
        }
    }
    return ($result);
}

/**
 * Returns cached array of all jobtypes data as id=>jobtype data
 * 
 * @return array
 */
function jt_JobTypeGetAllDataCached() {
    $cacheTimeout=3600;
    $cacheKey='JOBTYPES_DATA';
    $cache=new UbillingCache();
    $result=array();

    $result=$cache->get($cacheKey,$cacheTimeout);
    if(empty($result)){
        $result=jt_JobTypeGetAllData();
        $cache->set($cacheKey,$result,$cacheTimeout);
    }
    return ($result);
}

/**
 * Returns all jobtypes custom stylesheets for jq fullcalendar listing
 * 
 * @return string
 */
function jt_JobTypeGetColorStyles() {
    $customJobColorStyle = wf_tag('style');
    $alljobcolors = jt_JobTypeGetAllColorsCached();
    if (!empty($alljobcolors)) {
        foreach ($alljobcolors as $jcio => $eachjobcolor) {
            if (!empty($eachjobcolor)) {
                $customJobColorStyleName = 'jobcolorcustom_' . $jcio;
                $customJobColorStyle .= '.' . $customJobColorStyleName . ',
                                                   .' . $customJobColorStyleName . ' div,
                                                   .' . $customJobColorStyleName . ' span {
                                                        background-color: ' . $eachjobcolor . '; 
                                                        border-color: ' . $eachjobcolor . '; 
                                                        color: #FFFFFF;           
                                                    }';
            }
        }
    }
    //anyone optional coloring

    $customJobColorStyle .= '.jobcoloranyone,
                                                   .jobcoloranyone div,
                                                   .jobcoloranyone span {
                                                        background-color: #d04e00; 
                                                        border-color: #d04e00; 
                                                        color: #FFFFFF;       
                                                    }';
                                                    
    $customJobColorStyle .= wf_tag('style', true).PHP_EOL;
    return ($customJobColorStyle);
}

