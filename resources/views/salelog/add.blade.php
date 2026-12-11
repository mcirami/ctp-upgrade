@extends("layouts.master")
@section('content')

    <!--right_panel-->
    <div class="right_panel" id="root">
        <div class="white_box_outer">
            <div class="heading_holder value_span9"><span class="lft">Add Sale</span></div>
            <div class="white_box value_span8">

                <form action="/sales/add" method="post" id="form" enctype="multipart/form-data">
                    {{csrf_field()}}


                    <div class="left_con01">
                        <p>
                            <label class="value_span9" for="affiliateSelect">Affiliate</label>
                            <select name="affiliate" id="affiliateSelect" required disabled>
                                <option value="">Loading affiliates…</option>
                            </select>
                            <input type="text" id="affiliateSearch" placeholder="Search affiliates..."
                                   style="margin-top:10px;">
                        </p>


                        <p>
                            <label class="value_span9">Date</label>
                            <input type="text" name="date" id="date" value="<?= date("Y-m-d H:i:s"); ?>">
                            <span class="small_txt value_span10">timestamps stored in utc</span>
                        </p>


                        <span class="btn_yellow"> <input type="submit" name="button"
                                                         class="value_span6-2 value_span2 value_span1-2"
                                                         id="createSaleButton" disabled value="Create Sale"/></span>

                    </div>

                    <div class="right_con01">
                        <p>
                            <label class="value_span9" for="offerSelect">Offer</label>
                            <select name="offer" id="offerSelect" required disabled>
                                <option value="">Select an affiliate first</option>
                            </select>
                            <input type="text" id="offerSearch" placeholder="Search offers..."
                                   style="margin-top:10px;">
                        </p>

                        <p>
                            <label class="value_span9">
                                <input type="checkbox" class="fixCheckBox" id="customPayoutCheckBox">Custom
                                Payout</label>
                            <input disabled
                                   type="number" name="customPayout" id="customPayout"
                                   step="0.10"
                                   value="0.00">
                        </p>
                    </div>
                    <p id="saleLoadStatus" role="status" aria-live="polite"></p>
                </form>
            </div>
        </div>


        @endsection


        @section('footer')
            <script type="text/javascript">

                $(document).ready(function () {
                    $('#date').datetimepicker({dateFormat: 'yy-mm-dd', timeFormat: 'hh:mm:ss'});
                });

            </script>

            <script src="{{ $webroot }}js/manual-sale.js?v=1"></script>
@endsection
