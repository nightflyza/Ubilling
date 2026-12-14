<?php

if (cfr('CASHTYPES')) {

    /**
     * Returns default cash type setting form
     * 
     * @return string
     */
    function web_CashCashtypeDefaultForm() {
        $defCashType = zb_StorageGet('DEF_CT');
        if (empty($defCashType)) {
            $defCashType = 'NOP';
        }

        $allCashTypes = zb_CashGetAllCashTypes();

        $inputs = wf_Selector('setdefaultcashtype', $allCashTypes, __('Current default cashtype for manual input'), $defCashType, false).' ';
        $inputs .= wf_Submit(__('Set as default cash type'));
        $result = wf_Form('', 'POST', $inputs, 'glamour');
        return ($result);
    }

    if (ubRouting::checkGet('action')) {
        // delete cash type
        if (ubRouting::get('action') == 'delete') {
            $cashtypeid = ubRouting::get('id', 'int');
            //check for default cash type
            if ($cashtypeid != 1) {
                zb_CashDeleteCashtype($cashtypeid);
                ubRouting::nav('?module=cashtypes');
            } else {
                show_error(__('You know, we really would like to let you perform this action, but our conscience does not allow us to do'));
            }
        }

        //cash type editing and form here
        if (ubRouting::get('action') == 'edit') {
            $cashtypeid = ubRouting::get('id', 'int');

            if (ubRouting::checkPost('editcashtype')) {
                simple_update_field('cashtype', 'cashtype', ubRouting::post('editcashtype'), "WHERE `id`='" . $cashtypeid . "'");
                log_register('CASHTYPE EDIT [' . $cashtypeid . ']');
                ubRouting::nav('?module=cashtypes');
            }

            $cashtypename = zb_CashGetTypeName($cashtypeid);
            $editinputs = wf_TextInput('editcashtype', 'Cash type', $cashtypename, true, 20);
            $editinputs .= wf_Submit('Save');
            $editform = wf_Form('', 'POST', $editinputs, 'glamour');
            $editform .= wf_delimiter(0);
            $editform .= wf_BackLink('?module=cashtypes', 'Back', true);
            show_window(__('Edit') . ' ' . __('Cash type') . ' "' . __($cashtypename) . '"', $editform);
        }
    }

    //creating new cash type
    if (ubRouting::checkPost('newcashtype', false)) {
        $newcashtype = ubRouting::post('newcashtype', 'mres');
        if (!empty($newcashtype)) {
            zb_CashCreateCashType($newcashtype);
            ubRouting::nav('?module=cashtypes');
        } else {
            show_error(__('No all of required fields is filled'));
        }
    }

    //setting default cashtype
    if (ubRouting::checkPost('setdefaultcashtype')) {
        zb_StorageSet('DEF_CT', ubRouting::post('setdefaultcashtype'));
        log_register('CASHTYPE SET DEFAULT [' . ubRouting::post('setdefaultcashtype', 'int') . ']');
        ubRouting::nav('?module=cashtypes');
    }



    if (ubRouting::get('action') != 'edit') {

        //creation and default cash type forms here with existing cash types list
        $fieldname = __('Cash type');
        $fieldkey = 'cashtype';
        $formurl = '?module=cashtypes';
        $olddata = zb_CashGetAlltypes();

        $form = web_EditorTableDataFormOneField($fieldname, $fieldkey, $formurl, $olddata);

        show_window(__('Edit payment types'), $form);
        show_window(__('Default cash type'), web_CashCashtypeDefaultForm());
    }
} else {
    show_error(__('You cant control this module'));
}
