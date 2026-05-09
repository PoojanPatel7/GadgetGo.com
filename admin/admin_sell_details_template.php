<div class="p-6 max-w-4xl mx-auto w-full animate-fade-in">
    
    <div class="flex justify-between items-start mb-6">
        <div>
            <div class="flex items-center gap-3 mb-1">
                <h1 class="text-2xl font-bold text-gray-800"><?php echo $data['brand_name'].' '.$data['model_name']; ?></h1>
                <span class="badge badge-<?php echo strtolower($data['status']); ?> text-sm"><?php echo $data['status']; ?></span>
            </div>
            <p class="text-sm text-gray-500">Request ID: #<?php echo $data['request_id']; ?> • <i class="fas fa-clock"></i> <?php echo date('d M Y', strtotime($data['created_at'])); ?></p>
        </div>
        <div class="text-right">
            <p class="text-2xl font-bold text-emerald-600">₹<?php echo number_format($data['best_price']); ?></p>
            <p class="text-xs text-gray-400 font-bold uppercase">Approved Price</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        
        <div class="lg:col-span-2 space-y-6">
            
            <div class="grid grid-cols-2 gap-4">
                <div class="aspect-video bg-white rounded-xl border border-gray-200 flex items-center justify-center overflow-hidden relative group">
                    <?php if($f_img): ?><img src="<?php echo $f_img; ?>" class="h-full w-full object-contain"><?php else: ?><span class="text-xs text-gray-400">No Front Img</span><?php endif; ?>
                    <span class="absolute bottom-2 left-2 bg-black/50 text-white text-[10px] px-2 py-1 rounded">Front</span>
                </div>
                <div class="aspect-video bg-white rounded-xl border border-gray-200 flex items-center justify-center overflow-hidden relative">
                    <?php if($b_img): ?><img src="<?php echo $b_img; ?>" class="h-full w-full object-contain"><?php else: ?><span class="text-xs text-gray-400">No Back Img</span><?php endif; ?>
                    <span class="absolute bottom-2 left-2 bg-black/50 text-white text-[10px] px-2 py-1 rounded">Back</span>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-gray-200 p-5">
                <h3 class="font-bold text-gray-800 mb-4 border-b pb-2">Device Condition</h3>
                <div class="grid grid-cols-2 gap-y-3 text-sm">
                    <div class="text-gray-500">RAM / ROM</div><div class="font-bold"><?php echo $data['ram']; ?>GB / <?php echo $data['rom']; ?>GB</div>
                    <div class="text-gray-500">Color</div><div class="font-bold"><?php echo $data['color_name']; ?></div>
                    <div class="text-gray-500">Screen</div><div class="font-bold"><?php echo $data['screen_condition']; ?></div>
                    <div class="text-gray-500">Body</div><div class="font-bold"><?php echo $data['body_condition']; ?></div>
                    <div class="text-gray-500">Battery</div><div class="font-bold"><?php echo $data['battery_condition']; ?> (<?php echo $data['battery_life']; ?>)</div>
                    <div class="text-gray-500">Accessories</div><div class="font-bold"><?php echo $data['has_charger_box']?'Box & Charger':'None'; ?></div>
                </div>
            </div>

        </div>

        <div class="space-y-6">
            
            <div class="bg-white rounded-xl border border-gray-200 p-5">
                <h3 class="font-bold text-xs text-gray-400 uppercase mb-3">Customer</h3>
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center text-blue-600 font-bold"><?php echo substr($data['u_name'],0,1); ?></div>
                    <div>
                        <p class="font-bold text-sm text-gray-800"><?php echo $data['u_name']; ?></p>
                        <p class="text-xs text-gray-500"><?php echo $data['phone_no']; ?></p>
                    </div>
                </div>
                <div class="mt-3 text-xs text-gray-500 bg-gray-50 p-2 rounded">
                    <i class="fas fa-map-marker-alt text-red-400"></i> <?php echo $data['area'].', '.$data['city'].' - '.$data['pincode']; ?>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-gray-200 p-5 shadow-sm">
                <h3 class="font-bold text-gray-800 mb-4">Action Center</h3>
                
                <?php if($data['status'] == 'Pending' || $data['status'] == 'Rejected'): ?>
                    <div class="mb-4">
                        <label class="text-xs font-bold text-gray-500">Set Final Offer (₹)</label>
                        <input type="number" id="approvePrice" class="w-full p-2 border rounded mt-1 font-bold text-gray-800" value="<?php echo $data['best_price'] ?: 0; ?>">
                    </div>
                    <div class="flex gap-2">
                        <button onclick="runAction('approve', <?php echo $req_id; ?>)" class="flex-1 bg-blue-600 text-white py-2 rounded text-sm font-bold hover:bg-blue-700">Approve</button>
                        <button onclick="runAction('reject', <?php echo $req_id; ?>)" class="bg-red-50 text-red-600 px-3 rounded border border-red-100 hover:bg-red-100"><i class="fas fa-times"></i></button>
                    </div>
                <?php endif; ?>

                <?php if($data['status'] == 'Approved'): ?>
                    <div class="mb-4 pt-4 border-t">
                        <label class="text-xs font-bold text-gray-500 mb-1 block">Assign Field Agent</label>
                        <select id="empSelect" class="w-full p-2 border rounded text-sm bg-gray-50 mb-2">
                            <option value="">Select Agent</option>
                            <?php foreach($employees as $e): ?>
                                <option value="<?php echo $e['emp_id']; ?>" <?php echo $data['employee_id']==$e['emp_id']?'selected':''; ?>>
                                    <?php echo $e['name'].' ('.$e['assigned_city'].')'; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button onclick="runAction('assign_emp', <?php echo $req_id; ?>)" class="w-full bg-slate-800 text-white py-2 rounded text-xs font-bold">Assign / Reassign</button>
                    </div>
                <?php endif; ?>

                <?php if($data['status'] == 'Picked Up' && $data['payout_status'] != 'Paid'): ?>
                    <div class="mt-4 pt-4 border-t bg-green-50 p-3 rounded border border-green-100">
                        <p class="text-xs font-bold text-green-800 mb-2">Device Picked Up!</p>
                        <p class="text-xs text-green-700 mb-2">Final Amount: <b>₹<?php echo number_format($data['final_agreed_price']); ?></b></p>
                        <button onclick="runAction('mark_paid', <?php echo $req_id; ?>)" class="w-full bg-green-600 text-white py-2 rounded text-xs font-bold shadow-sm">Mark as Paid (Send Receipt)</button>
                    </div>
                <?php endif; ?>

                <?php if($data['payout_status'] == 'Paid'): ?>
                    <div class="mt-4 text-center p-3 bg-gray-50 rounded border border-gray-200">
                        <i class="fas fa-check-circle text-green-500 text-2xl mb-1"></i>
                        <p class="text-xs font-bold text-gray-600">Transaction Complete</p>
                    </div>
                <?php endif; ?>

            </div>

        </div>
    </div>
</div>