<?php


namespace App\Services\Block;


use App\Models\Block\Card;
use App\Models\Block\CardSell;
use App\Models\Block\Recording;
use App\Models\User;
use Carbon\Carbon;

class BlockService
{
    /**
     * @var mixed
     */
    public $user;


    /**
     * BlockService constructor.
     */
    public function __construct()
    {
        $this->user = User::modelGurd();
    }


    public function GetCardBetweentWorth($worth, $id = 0)
    {
        $where = [
            ['min_worth_price', '<=', $worth],
            ['max_worth_price', '>=', $worth],
        ];
        $method = "get";
        if ($id) {
            $where = array_merge($where, [
                ['id', '=', $id]
            ]);
            $method = 'first';
        }
        return Card::where($where)->$method();
    }

    /**
     * @param $img
     * @return string
     */
    public function FullImage($img)
    {
        return config("filesystems.disks.admin.url") . $img;
    }


    /** 图鉴列表（兼容旧返回） */
    public function Cardlist()
    {
        return $this->CardListPayload()['cards'];
    }

    /**
     * 首页卡片接口数据（后端只负责数据，前端负责渲染/倒计时）
     */
    public function CardListPayload()
    {
        $now = Carbon::now();
        $list = Card::select([
            'id', 'name', 'levelname', 'begin_time', 'end_time', 'pic',
            'min_worth_price', 'max_worth_price', 'reserve_price',
            'adopt_price', 'profit_day', 'profit_rate',
            'bestow1', 'bestow3'
        ])->orderBy('id', 'asc')->get();
        if ($list == null || $list->isEmpty()) {
            return ['server_time' => $now->timestamp, 'cards' => []];
        }

        $authUser = $this->user ? $this->user->user() : null;
        $uid = $authUser ? $authUser->id : 0;
        $cards = $list->toArray();
        $cardIds = array_column($cards, 'id');
        $ymd = $now->format('Ymd');

        $sellMap = [];
        $sellQuery = CardSell::select(['id', 'card_id'])
            ->whereIn('card_id', $cardIds)
            ->where('is_sale', 1)
            ->where('lock', 0);
        if ($uid) {
            $sellQuery->where('uid', '!=', $uid);
        }
        foreach ($sellQuery->get() as $sell) {
            if (!isset($sellMap[$sell->card_id])) {
                $sellMap[$sell->card_id] = (int) $sell->id;
            }
        }

        $reservedMap = [];
        $winningMap = [];
        if ($uid && !empty($cardIds)) {
            $reserved = Recording::select(['card_id'])
                ->where('uid', $uid)
                ->where('ymd', $ymd)
                ->where('type', 1)
                ->where('winbidding', 0)
                ->whereIn('card_id', $cardIds)
                ->get();
            foreach ($reserved as $row) {
                $reservedMap[(int) $row->card_id] = true;
            }

            $winning = Recording::select(['card_id'])
                ->where('uid', $uid)
                ->where('ymd', $ymd)
                ->where('winbidding', 1)
                ->where('userhave', 0)
                ->whereIn('card_id', $cardIds)
                ->get();
            foreach ($winning as $row) {
                $winningMap[(int) $row->card_id] = true;
            }
        }

        $cardlist = [];
        foreach ($cards as $card) {
            $beginTs = strtotime($card['begin_time']);
            $endTs = strtotime($card['end_time']);
            $item = [
                'id' => (int) $card['id'],
                'name' => $card['name'],
                'levelname' => $card['levelname'],
                'begin_time' => $card['begin_time'],
                'end_time' => $card['end_time'],
                'begin_time_int' => $beginTs,
                'end_time_int' => $endTs,
                'pic' => $this->FullImage($card['pic']),
                'min_worth_price' => $card['min_worth_price'],
                'max_worth_price' => $card['max_worth_price'],
                'reserve_price' => $card['reserve_price'],
                'adopt_price' => $card['adopt_price'],
                'profit_day' => $card['profit_day'],
                'profit_rate' => $card['profit_rate'],
                'bestow1' => $card['bestow1'],
                'bestow3' => $card['bestow3'],
                'cardsell_id' => $sellMap[(int) $card['id']] ?? 0,
                'reserved' => !empty($reservedMap[(int) $card['id']]),
                'winning' => !empty($winningMap[(int) $card['id']]),
            ];
            $item['statusinfo'] = $this->CardStatusInfo($item, $item['reserved'], $item['winning']);
            $item['htmlinfo'] = $this->HtmlInfoNode($card); // 兼容旧前端
            $cardlist[] = $item;
        }

        return [
            'server_time' => $now->timestamp,
            'cards' => $cardlist,
        ];
    }

    public function HtmlInfoNode($card)
    {
        $jiazhi = CreditNumberFormat($card['min_worth_price'], 2) . '~' . CreditNumberFormat($card['max_worth_price'], 2);
        $lingyangshijian = $card['begin_time'] . '-' . $card['end_time'];
        $jifen = CreditNumberFormat($card['reserve_price'], 2) . '/' . CreditNumberFormat($card['adopt_price'], 2);
        $heyue = $card['profit_day'] . '天/' . $card['profit_rate'] . "%";
        $dengji = $card['levelname'];
        $html = "<div>价值:<span>{$jiazhi}</span></div>"
            . "<div>领养时间:<span>{$lingyangshijian}</span></div>"
            . "<div>预约/即抢领养积分:<span>{$jifen}</span></div>"
            . "<div>智能合约收益:<span>{$heyue}</span></div>"
            . "<div>等级:<span>{$dengji}</span></div>"
            . $this->wahtml($card);
        return $html;
    }

    public function wahtml($card)
    {
        $wahtml = '';
        $shouyicredit = CardBestow2credit();
        foreach ($shouyicredit as $b => $c) {
            $cc = CreditChinese($c);
            $baifen = $card[$b] ?? 0;
            $wahtml .= "<div>可挖{$cc}:<span>{$baifen}</span></div>";
        }
        return $wahtml;
    }


    /**
     *  1 预约
     *  2 倒计时
     *  3 领养
     *  4 繁殖中
     *  5 待领养
     * @param $card
     * @return array
     */
    public function CardStatusInfo(&$card, $hasReserved = false, $hasWinning = false)
    {

        $now = Carbon::now();
        $begin = Carbon::parse($card['begin_time']);
        $end = Carbon::parse($card['end_time']);
        $begin_time_timestamp = $begin->timestamp;
        $end_time_timestamp = $end->timestamp;
        $keyilingqu = $now->timestamp >= $begin_time_timestamp && $now->timestamp <= $end_time_timestamp;
        $b_surplus = $begin_time_timestamp - $now->timestamp;
        $e_surplus = $now->timestamp - $end_time_timestamp;

        $statusint = 1; // 预约
        $daojishi = 90;
        $info = '';

        if ($now->lt($begin)) {
            $statusint = $b_surplus <= $daojishi ? 2 : 1;
        } elseif ($now->betweenIncluded($begin, $end)) {
            $statusint = empty($card['cardsell_id']) ? 4 : 3;
            if ($statusint === 4) {
                $info = '暂无可领养';
            }
        } else {
            $statusint = 4;
            $info = '已结束';
        }

        // 预约/中标 显示待领养；可领养时间内优先可领养
        if (($hasReserved || $hasWinning) && $statusint !== 4) {
            $statusint = $keyilingqu ? 3 : 5;
        }

        return [
            'index' => $card['id'],
            'cardsell_id' => $card['cardsell_id'],
            'info' => $info,
            'status' => $statusint,
            'begin_diff' => $b_surplus,
            'end_diff' => $e_surplus
        ];
    }

    /**
     * 获取发布人信息
     * @param $card
     * @return array|mixed
     */
    public function GetCardReleaseUser($card)
    {
        $authUser = $this->user ? $this->user->user() : null;
        $query = CardSell::inRandomOrder()->select(['id'])->where([
            'card_id' => $card['id'],
            'is_sale' => 1,
            'lock' => 0,
        ]);
        if ($authUser) {
            $query->where('uid', '!=', $authUser->id);
        }
        $usersell = $query->first();
        if ($usersell == null) {
            return 0;
        }
        return $usersell['id'];
    }


}
