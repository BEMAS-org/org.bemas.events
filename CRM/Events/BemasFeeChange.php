<?php

/**
 * Keeps a contribution's total in line with its line items after "Change fee"
 * (Change selections) on a registration.
 *
 * Works around a CiviCRM core issue (seen on 6.16.10) WITHOUT a core patch:
 * CRM_Price_BAO_LineItem::_recordAdjustedAmt() compares the new line total
 * with the amount already paid. When they are equal (typically: a fee was
 * changed, then changed back to the option that was paid for), core only
 * resets the contribution status to Completed and does not write the new
 * total, so total_amount keeps the previous value while the line items and
 * the financial items already show the new one.
 *
 * Every other fee change is handled correctly by core and is not touched here:
 * the correction only runs when the total differs from the line items AND the
 * line items equal the paid amount. If core fixes this one day, the condition
 * is simply never met.
 */
class CRM_Events_BemasFeeChange {

  /**
   * Called from hook_civicrm_postProcess for CRM_Event_Form_ParticipantFeeSelection.
   *
   * @param CRM_Event_Form_ParticipantFeeSelection $form
   */
  public static function onFeeSelectionPostProcess($form) {
    $contributionId = (int) $form->getContributionID();
    if (!$contributionId) {
      return;
    }

    $contribution = \Civi\Api4\Contribution::get(FALSE)
      ->addSelect('total_amount', 'paid_amount')
      ->addWhere('id', '=', $contributionId)
      ->execute()->first();
    if (!$contribution) {
      return;
    }

    $total = (float) $contribution['total_amount'];
    $paid = (float) $contribution['paid_amount'];
    $lines = (float) CRM_Price_BAO_LineItem::getLineTotal($contributionId);

    $totalIsStale = abs($total - $lines) >= 0.01;
    $linesEqualPaid = abs($lines - $paid) < 0.01;
    if (!$totalIsStale || !$linesEqualPaid) {
      return;
    }

    // Same kind of write as core's _recordAdjustedAmt(): the amounts only,
    // without triggering the contribution's financial processing (the line
    // items and financial items were already adjusted by core).
    $dao = new CRM_Contribute_BAO_Contribution();
    $dao->id = $contributionId;
    $dao->total_amount = $dao->net_amount = $lines;
    $dao->save();

    Civi::log()->info('BEMAS events: contribution {id} total corrected from {old} to {new} after a fee change back to the paid amount (core leaves the old total).', [
      'id' => $contributionId,
      'old' => $total,
      'new' => $lines,
    ]);
  }

}
