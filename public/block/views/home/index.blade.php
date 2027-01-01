@extends('layouts.app')


@section('header')
    <link rel="stylesheet" href="/block/css/zpui.css">
    <link rel="stylesheet" href="/block/css/all.css">
    <link rel="stylesheet" href="/block/css/index.css">
@endsection

@section('appcontent')
    <div class="page index">

        <div class="imgBox" onclick="window.location.reload()"><img src="/block/images/index-header.png?v=4" alt=""/>
        </div>

        <div class="page-bd">
            <div class="piglist">
                {{--产品列表开始--}}

                {{--            <div class="box" id="pig_level_1">--}}
                {{--                <div class="background-block">--}}
                {{--                </div>--}}
                {{--                <div class="pigimg">--}}
                {{--                    <img src="" alt="">--}}
                {{--                </div>--}}
                {{--                <div class="info fs22">--}}
                {{--                    <div>价值:<span>2000-3000</span></div>--}}
                {{--                    <div>领养时间:<span>12:00:00-12:30:00</span></div>--}}
                {{--                    <div>预约/即抢领养积分:<span>20.00/30.00</span>--}}
                {{--                    </div>--}}
                {{--                    <div>智能合约收益:<span>5天/30%</span></div>--}}
                {{--                    <div>可挖DTC:<span>10枚</span></div>--}}
                {{--                    <div>可挖成就点:<span>30点</span></div>--}}
                {{--                </div>--}}
                {{--                <div class="game_btn ">--}}
                {{--                    <div class='button   fs28 fw_b buttoning level_btn' onclick="">--}}
                {{--                        状态加载中--}}
                {{--                    </div>--}}
                {{--                </div>--}}
                {{--                <div class="name-box"><span class="goods-name fs34 fw_b"></span></div>--}}
                {{--                    <a class="rule-box" onclick="showRuleInfo(0)">--}}
                {{--                            <img src="/block/images/rule_info.png">--}}
                {{--                            <span class="text">详情</span>--}}
                {{--                    </a>--}}
                {{--            </div>--}}

                {{--产品列表结束--}}
            </div>

            <div class="rucian_tc" id="popupinfo" style="display: none">
                <div class="rucian_tctop">
                    <img id="popupinfoimg" src="" alt="" style="width: 70%;margin: 0 auto;">
                    <div class="rucian_ddlq"></div>
                    <a href="javascript:;" class="flex flex-center rucian_now" onclick="wozhidaol()">知道了</a>
                </div>
            </div>
            <style>
                .index .page-bd .piglist .box .pigimg img {
                    width: 1.9rem;
                    height: 1.9rem;
                }

                .rucian_tc {
                    width: 100%;
                    height: 100%;
                    position: fixed;
                    top: 0;
                    left: 0;
                    background-color: rgba(0, 0, 0, 0.48);
                    z-index: 1000;
                }

                .rucian_tctop {
                    /* background-color: rgb(255, 255, 255); */
                    width: 350px;
                    height: 350px;
                    position: absolute;
                    top: 50%;
                    left: 50%;
                    margin-left: -175px;
                    margin-top: -175px;
                    text-align: center;
                    border-radius: 7px;
                    perspective: 800px;
                }

                .rucian_ddlq {
                    color: rgb(255, 255, 255);
                    margin-top: 10px;
                    font-size: 17px;
                }

                .rucian_now {
                    height: 50px;
                    border-top: 1px solid rgba(0, 0, 0, 0.1);
                    /* color: rgb(0, 0, 0); */
                    color: rgb(255, 255, 255);
                }

                .index .page-bd .piglist .box .info div span {
                    color: #FFEB3B;
                    padding-left: 10px;
                }
            </style>

            <audio src="/block/audio/error.wav" id="mp3error"></audio>
            <audio src="/block/audio/success.wav" id="mp3successs"></audio>

        </div>


        <script>
            var cardTimers = {};
            var listRefreshTimer = null;
            var serverTimeOffset = 0; // 本地时间与服务端时间差（秒）
            var latestCards = [];

            window.onload = function () {
                //列表加载
                renderAjax();
                //公告加载
                onloadannouncement();
                // 定时刷新，避免卡片库存/状态过期（无需手动刷新）
                // 临近开抢时更频繁刷新，其他时间低频刷新，减少无效请求
                function scheduleListRefreshLoop() {
                    var delay = getNextRefreshDelay();
                    listRefreshTimer = setTimeout(function () {
                        if (!$("#popupinfo").is(":visible")) {
                            renderAjax(true);
                        }
                        scheduleListRefreshLoop();
                    }, delay);
                }
                scheduleListRefreshLoop();
            }

            document.addEventListener('visibilitychange', function () {
                if (!document.hidden && !$("#popupinfo").is(":visible")) {
                    renderAjax(true);
                }
            });

            function clearCardTimers() {
                Object.keys(cardTimers).forEach(function (k) {
                    clearInterval(cardTimers[k]);
                });
                cardTimers = {};
            }

            function nowServerTs() {
                return Math.floor(Date.now() / 1000) + serverTimeOffset;
            }

            function getNextRefreshDelay() {
                if (!latestCards || latestCards.length === 0) return 15000;
                var now = nowServerTs();
                var minToBegin = Infinity;
                $.each(latestCards, function (_, item) {
                    var begin = parseInt(item.begin_time_int, 10) || 0;
                    var end = parseInt(item.end_time_int, 10) || 0;
                    if (begin > now) minToBegin = Math.min(minToBegin, begin - now);
                    if (now >= begin && now <= end) minToBegin = Math.min(minToBegin, 0);
                });
                if (minToBegin <= 0) return 5000;      // 开抢中
                if (minToBegin <= 90) return 2000;     // 倒计时临近
                if (minToBegin <= 300) return 5000;    // 5分钟内
                return 15000;                          // 其他时间低频
            }

            function renderAjax(silent) {
                $.ajax({
                    url: "{{route("block.home.doindex")}}",
                    type: "POST",
                    data: {"page": 1},
                    success: function (res) {
                        if (res.code) {
                            if (res.data && res.data.server_time) {
                                serverTimeOffset = parseInt(res.data.server_time, 10) - Math.floor(Date.now() / 1000);
                            }
                            var cards = (res.data && (res.data.cards || res.data.cardlist)) || [];
                            latestCards = cards;
                            clearCardTimers();
                            $(".piglist").html('');
                            renderHtml(cards);
                        }
                    },
                    error: function () {
                        if (!silent) layerinfo("码农正在努力修复中");
                    }
                });
            }

            function getStatusInfo(item) {
                // 后端兜底状态 + 前端按服务端时间实时计算（减少刷新依赖）
                var begin = parseInt(item.begin_time_int, 10) || 0;
                var end = parseInt(item.end_time_int, 10) || 0;
                var now = nowServerTs();
                var bDiff = begin - now;
                var eDiff = now - end;
                var status = 1;
                if (now < begin) {
                    status = bDiff <= 90 ? 2 : 1;
                } else if (now <= end) {
                    status = (parseInt(item.cardsell_id, 10) || 0) > 0 ? 3 : 4;
                } else {
                    status = 4;
                }
                if ((item.reserved || item.winning) && status !== 4) {
                    status = (now >= begin && now <= end) ? 3 : 5;
                }
                return {
                    index: item.id,
                    status: status,
                    begin_diff: bDiff,
                    end_diff: eDiff,
                    cardsell_id: item.cardsell_id || 0
                };
            }


            function buyproduct(obj, id) {
                if (obj.is(".fanzhi")) {
                    console.log("领养成功" + id)
                    //可以领养
                    $.ajax({
                        url: "/",
                        type: 'POST',
                        data: {"id": id},
                        dataType: 'json',
                        success: function (res) {
                            if (res.code) {
                                setTimeout(function () {
                                    window.location.reload();
                                }, 2000)
                            }
                            layerinfo(res.msg)
                        }
                    });
                    return false;
                }
            }


            function esc(v) {
                return String(v == null ? '' : v)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }
            function fmtNum(v) {
                var n = parseFloat(v);
                if (isNaN(n)) return v;
                return (Math.round(n * 100) / 100).toFixed(2);
            }
            function renderCardInfo(item) {
                var value = fmtNum(item.min_worth_price) + '~' + fmtNum(item.max_worth_price);
                var timeRange = esc(item.begin_time) + '-' + esc(item.end_time);
                var score = fmtNum(item.reserve_price) + '/' + fmtNum(item.adopt_price);
                var profit = esc(item.profit_day) + '天/' + esc(item.profit_rate) + '%';
                var level = esc(item.levelname || '');
                var bestow1 = (item.bestow1 == null ? 0 : item.bestow1);
                var bestow3 = (item.bestow3 == null ? 0 : item.bestow3);
                return ''
                    + '<div>价值:<span>' + value + '</span></div>'
                    + '<div>领养时间:<span>' + timeRange + '</span></div>'
                    + '<div>预约/即抢领养积分:<span>' + score + '</span></div>'
                    + '<div>智能合约收益:<span>' + profit + '</span></div>'
                    + '<div>等级:<span>' + level + '</span></div>'
                    + '<div>可挖USDT:<span>' + esc(bestow1) + '</span></div>'
                    + '<div>可挖DTC:<span>' + esc(bestow3) + '</span></div>';
            }

            function renderHtml(datalist) {
                if (!datalist || datalist.length === 0) {
                    $(".piglist").html('<div class="fs24 color_9" style="text-align:center;padding:40px 0;">暂无数据</div>');
                    return;
                }
                var html = "";
                $.each(datalist, function (index, item) {
                    var statusinfo = getStatusInfo(item);
                    html += '<div class="box" id="pig_level_' + item.id + '">'
                        + '<div class="background-block"></div>'
                        + '<div class="pigimg"> <img src="' + esc(item.pic) + '" alt="' + esc(item.name) + '"></div>'
                        + '<div class="info fs22">'
                        + renderCardInfo(item)
                        + '</div>'
                        + '<div class="game_btn" data-cardsellid="' + esc(item.cardsell_id || 0) + '"> ' + btn_style(statusinfo, item) + '</div>'
                        + '<div class="name-box"><span class="goods-name fs34 fw_b">' + esc(item.name) + '</span></div>'
                        + '</div>';
                });
                $(".piglist").html(html);
            }

            function setCardButton(cardId, html) {
                $('#pig_level_' + cardId).find('div.game_btn').html(html);
            }

            function btn_style(statusinfo, item) {
                var cardId = statusinfo.index;
                switch (statusinfo.status) {
                    case 1:
                        return '<div class="button fs28 fw_b buttoned level_btn buttionClick" style="background: #0BB20C" data-type="1" data-index="' + cardId + '" >预约</div>';
                    case 2:
                        var maxtime = parseInt(statusinfo.begin_diff, 10) || 0;
                        var renderCountdown = function () {
                            var left = parseInt(item.begin_time_int, 10) - nowServerTs();
                            if (left > 0) {
                                var jishi = Math.floor(left / 60) + "分" + Math.floor(left % 60) + "秒";
                                setCardButton(cardId, '<div class="button fs28 fw_b buttoning level_btn" >' + jishi + '</div>');
                                return;
                            }
                            clearInterval(cardTimers[cardId]);
                            delete cardTimers[cardId];
                            // 到点后刷新列表，拿最新状态和可售卖ID（避免按钮状态过期）
                            renderAjax(true);
                        };
                        if (cardTimers[cardId]) {
                            clearInterval(cardTimers[cardId]);
                        }
                        // 先渲染一次，再启动定时器
                        setTimeout(renderCountdown, 0);
                        cardTimers[cardId] = setInterval(renderCountdown, 1000);
                        if (maxtime > 0) {
                            var j0 = Math.floor(maxtime / 60) + "分" + Math.floor(maxtime % 60) + "秒";
                            return '<div class="button fs28 fw_b buttoning level_btn" >' + j0 + '</div>';
                        }
                        return '<div class="button fs28 fw_b buttoning level_btn">即将开始</div>';
                    case 3:
                        return '<div class="button fs28 fw_b buttoning level_btn buttionClick"  style="background: red" data-type="2" data-index="' + cardId + '">领养</div>';
                    case 4:
                        return '<div class="button fs28 fw_b buttoning level_btn" style="background:linear-gradient(rgb(133, 101, 49) 0%, rgb(210, 148, 46) 100%)" data-index="' + cardId + '">繁殖中</div>';
                    case 5:
                        return '<div class="button fs28 fw_b buttoning level_btn" style="background: red" data-type="3" data-index="' + cardId + '">待领取</div>';
                    default:
                        return '<div class="button fs28 fw_b buttoning level_btn">-</div>';
                }
            }


            $(document).on("click", ".buttionClick", function (e) {
                var $btn = $(this);
                if ($btn.data('loading')) return;
                var index = $btn.data('index');
                var type = parseInt($btn.data('type'), 10);
                var cardsell_id = $('#pig_level_' + index).find('div.game_btn').data('cardsellid');
                $btn.data('loading', true).addClass('buttoning');

                $.ajax({
                    url: "{{route("block.home.submit")}}",
                    type: 'POST',
                    data: {"index": index, "type": type, "cardsell_id": cardsell_id},
                    dataType: 'json',
                    success: function (res) {
                        if (res.code) {
                            if (type === 2) {
                                daojishijiazaihuoqujieguo(res.data && res.data.cardid ? res.data.cardid : index);
                            } else {
                                layerinfo(res.msg || "操作成功");
                                renderAjax(true);
                            }
                        } else {
                            $.alert(res.msg || "操作失败");
                            // 状态可能已变化（例如已被抢走/已到点），静默刷新
                            renderAjax(true);
                        }
                    },
                    error: function () {
                        layerinfo("码农正在努力修复中");
                    },
                    complete: function () {
                        $btn.data('loading', false).removeClass('buttoning');
                    }
                });
            });


            var snapupresultTime = null

            function daojishijiazaihuoqujieguo(cardid) {

                var maxtime = 60
                // var maxtime = 10
                snapupresultTime = setInterval(function () {
                    if (maxtime > 0) {
                        jishi = Math.floor(maxtime / 60) + "分" + Math.floor(maxtime % 60) + "秒";
                        popupinfo()
                        --maxtime;
                    } else {
                        $.hideLoading();
                        snapupresult(cardid)
                        clearInterval(snapupresultTime);
                    }
                }, 1000)
            }


            function popupinfo(status) {
                $("#popupinfo").show()
                var html = "等待領養結果<br>請不要關閉";
                var src = "/block/images/home/lingyangzhong.png";
                if (status == 1) {
                    document.getElementById('mp3error').play();
                    var html = "没有领取到爱宠继续努力<br><br>";
                    var src = "/block/images/home/shibai.png";
                } else if (status == 2) {
                    document.getElementById('mp3successs').play();
                    var html = "";
                    var src = "/block/images/home/chenggong.png";
                }
                $("#popupinfoimg").attr("src", src)
                $(".rucian_ddlq").html(html)
            }

            var wozhidaot1 = null

            function wozhidaol() {
                clearInterval(snapupresultTime);
                $("#popupinfo").hide();
                if (wozhidaot1) {
                    window.clearTimeout(wozhidaot1);
                }
                wozhidaot1 = window.setTimeout(function () {
                    renderAjax(true);
                }, 300);
            }


            function snapupresult(cardid) {
                $.ajax({
                    url: "{{route("block.home.snapupresult")}}",
                    type: 'POST',
                    data: {"cardid": cardid},
                    dataType: 'json',
                    success: function (res) {
                        if (res.code) {
                            //抽中
                            popupinfo(2)
                        } else {
                            popupinfo(1)
                        }
                        clearInterval(snapupresultTime);
                    },
                    error: function () {
                        layerinfo("码农正在努力修复中");
                    }
                });
            }


            // setTimeout(function() {
            //     $.hideLoading();
            // }, 3000)


            // html =   '<div class="button fs28 fw_b buttoning level_btn fanzhi"  >繁殖中</div>';
            // html = '<div class="button fs28 fw_b buttoning level_btn">倒计时20s</div>'    ;
            // html = '<div class="button fs28 fw_b buttoning level_btn" >待领养</div>';
            // html = '<div class="button fs28 fw_b buttoning level_btn kaijiang" id="lingyang" >领养</div>'
            // html = '<div class="button fs28 fw_b buttoned level_btn" id="yuyue" >预约</div>';


            function onloadannouncement() {
                var _user_read_announcement = localStorage.getItem("_user_read_announcement");
                if (_user_read_announcement == null) {
                    //首页公告
                    $.ajax({
                        url: "{{route("block.home.announcement")}}",
                        data: {},
                        type: 'POST',
                        dataType: "json",
                        success: function (res) {
                            if (res.code && res.data != null) {
                                layer.open({
                                    content: res.data.content,
                                    title: res.data.title,
                                    skin: 'layer_bg'
                                    // ,btn: ['我知道了']
                                });
                            }
                        },
                        error: function () {
                            $.alert("公告系统正在维护中")
                        }
                    })
                }
            }
            // 阅读一次
            $(document).click(function(){
                localStorage.setItem("_user_read_announcement",1);
            });

        </script>


    </div>


    <style>
        .index {
            background-image: url('/block/images/background.png');
            background-size: 100% 100%;
            background-repeat: no-repeat;
            overflow: auto;
            padding-bottom: 50px;
        }

        #fail .winning .red-head {
            background-image: url('/block/images/top1.png');
        }

        #fail .winning .red-body {
            background-image: url('/block/images/bottom2.png');
        }

        #fail .blin {
            background-image: url('/block/images/gold1.png');
        }
    </style>

@endsection

