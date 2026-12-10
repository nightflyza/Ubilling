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
function em_JobTypeEditForm($editjobId) {
    $result = '';
    $editjobId = ubRouting::filters($editjobId, 'int');
    $jobdata = stg_get_jobtype_name($editjobId);
    $jobcolor = stg_get_jobtype_color($editjobId);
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
function em_JobTypeSave($editjobId) {
    if (ubRouting::checkPost('editjobtype')) {
        $jobTypesDb = new NyanORM('jobtypes');
        $jobTypesDb->data('jobname', ubRouting::post('editjobtype', 'mres'));
        $jobTypesDb->data('jobcolor', ubRouting::post('editjobcolor', 'mres'));
        $jobTypesDb->where('id', '=', $editjobId);
        $jobTypesDb->save();

        ts_FlushJobtypesCache();

        log_register('JOBTYPE CHANGE [' . $editjobId . '] `' . ubRouting::post('editjobtype') . '`');
    }
}

/**
 * Renders jobtypes edit/creation/deletion form and list
 * 
 * @return void
 */
function em_JobTypeRenderList() {
    $result = '';
    $messages = new UbillingMessageHelper();
    $allJobTypes = ts_GetAllJobtypesDataCached();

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
    $creationLink = wf_modalAuto(wf_img_sized('skins/add_icon.png', $createJtLabel), $createJtLabel, em_JobTypeCreateForm());
    show_window(__('Job types') . ' ' . $creationLink, $result);
}

/**
 * Returns new job type creation form
 * 
 * @return string
 */
function em_JobTypeCreateForm() {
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
function stg_add_jobtype($jobtype, $jobcolor) {
    $jobtype = ubRouting::filters($jobtype,'safe');
    $jobcolor = ubRouting::filters($jobcolor,'mres');
    $jobtype = trim($jobtype);
    $jobcolor = ubRouting::filters($jobcolor,'mres');

    $jobTypesDb = new NyanORM('jobtypes');
    $jobTypesDb->data('jobname', $jobtype);
    $jobTypesDb->data('jobcolor', $jobcolor);
    $jobTypesDb->create();

    ts_FlushJobtypesCache();

    log_register('JOBTYPE ADD `' . $jobtype . '`');
}

/**
 * Deletes existing job type from database
 * 
 * @param int $id
 * 
 * @return void
 */
function stg_delete_jobtype($id) {
    $id = ubRouting::filters($id, 'int');
    $jobTypesDb = new NyanORM('jobtypes');
    $jobTypesDb->where('id', '=', $id);
    $jobTypesDb->delete();
    
    ts_FlushJobtypesCache();

    log_register('JOBTYPE DEL [' . $id . ']');
}

/**
 * Returns jobtype name by its ID
 * 
 * @param int $id
 * 
 * @return string
 */
function stg_get_jobtype_name($id) {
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
function stg_get_jobtype_color($id) {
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
function ts_GetAllJobtypes() {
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
function ts_FlushJobtypesCache() {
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
function ts_GetAllJobtypesCached() {
    $cacheTimeout=86400;
    $cacheKey='JOBTYPES';
    $cache=new UbillingCache();
    $result=array();
    $result=$cache->get($cacheKey,$cacheTimeout);
    if(empty($result)){
        $result=ts_GetAllJobtypes();
        $cache->set($cacheKey,$result,$cacheTimeout);
    }
    return ($result);
}

/**
 * Returns array of available jobtype colors as id=>color
 * 
 * @return array
 */
function ts_GetAllJobColors() {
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
function ts_GetAllJobColorsCached() {
    $cacheTimeout=3600;
    $cacheKey='JOBTYPES_COLORS';
    $cache=new UbillingCache();
    $result=array();
    $result=$cache->get($cacheKey,$cacheTimeout);
    if(empty($result)){
        $result=ts_GetAllJobColors();
        $cache->set($cacheKey,$result,$cacheTimeout);
    }
    return ($result);
}

/**
 * Returns array of all jobtypes data as id=>jobtype data
 * 
 * @return array
 */
function ts_GetAllJobtypesData() {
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
function ts_GetAllJobtypesDataCached() {
    $cacheTimeout=3600;
    $cacheKey='JOBTYPES_DATA';
    $cache=new UbillingCache();
    $result=array();

    $result=$cache->get($cacheKey,$cacheTimeout);
    if(empty($result)){
        $result=ts_GetAllJobtypesData();
        $cache->set($cacheKey,$result,$cacheTimeout);
    }
    return ($result);
}

/**
 * Returns all jobtypes custom stylesheets for jq fullcalendar listing
 * 
 * @return string
 */
function ts_GetAllJobtypesColorStyles() {
    $customJobColorStyle = wf_tag('style');
    $alljobcolors = ts_GetAllJobColorsCached();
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

