<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Services\CampaignHealthService;
use App\Services\CampaignService;

final class AnalyticsController extends Controller
{
    public function expected(): Response
    {
        $ws = $this->selectedWorkspaceId();
        $options = CampaignService::options($this->user, $ws);
        $cid = $this->request->intOrNull('campaign');
        if ($cid === null && count($options) === 1) {
            $cid = (int)array_key_first($options);
        }
        $analysis = null;
        $campaign = null;
        if ($cid) {
            $campaign = CampaignService::find($cid, $this->user, 'report.view');
            $analysis = CampaignHealthService::analyzeCampaign($campaign);
        }
        return $this->view('analytics/expected', [
            'pageTitle' => 'Expected vs. Actual',
            'options' => $options,
            'campaign' => $campaign,
            'analysis' => $analysis,
            'cid' => $cid,
            'styles' => ['reports'],
        ]);
    }
}
