# Writes lang/<l>/t.php of Bank out of one table, so that no language is ever short of a word.
import os
L = ('en', 'ar', 'de', 'es', 'fr', 'ru', 'zh')
W = {
'how': ('Send the money from your bank. With the reference it finds your bill by itself.', 'حوّل المبلغ من بنكك. بفضل المرجع يصل إلى فاتورتك تلقائياً.', 'Überweise den Betrag von deiner Bank. Mit der Referenz findet er deine Rechnung von selbst.', 'Envía el dinero desde tu banco. Con la referencia encuentra tu factura por sí solo.', 'Envoie l’argent depuis ta banque. Grâce à la référence, il trouve ta facture tout seul.', 'Отправьте деньги из своего банка. По назначению платёж сам найдёт ваш счёт.', '请通过您的银行转账。凭参考号会自动匹配到您的账单。'),
'owner': ('Account of', 'صاحب الحساب', 'Empfänger', 'Titular', 'Titulaire', 'Получатель', '收款人'),
'iban': ('IBAN', 'رقم الآيبان (IBAN)', 'IBAN', 'IBAN', 'IBAN', 'IBAN', 'IBAN'),
'bic': ('BIC', 'رمز البنك (BIC)', 'BIC', 'BIC', 'BIC', 'BIC', 'BIC'),
'bank': ('Bank', 'البنك', 'Bank', 'Banco', 'Banque', 'Банк', '银行'),
'amount': ('Amount', 'المبلغ', 'Betrag', 'Importe', 'Montant', 'Сумма', '金额'),
'code': ('Reference', 'المرجع', 'Referenz', 'Referencia', 'Référence', 'Назначение', '参考号'),
'copy': ('Copy', 'نسخ', 'Kopieren', 'Copiar', 'Copier', 'Копировать', '复制'),
'copied': ('Copied', 'تم النسخ', 'Kopiert', 'Copiado', 'Copié', 'Скопировано', '已复制'),
'scan': ('Scan it with your banking app', 'امسحه بتطبيق بنكك', 'Mit deiner Banking-App scannen', 'Escanéalo con la app de tu banco', 'Scanne-le avec l’appli de ta banque', 'Отсканируйте в приложении банка', '用银行应用扫描'),
'after': ('A transfer takes one to three days. Tell us when it is on its way, and nothing is turned off in the meantime.', 'يستغرق التحويل من يوم إلى ثلاثة أيام. أخبرنا عند إرساله، ولن نوقف شيئاً في هذه الأثناء.', 'Eine Überweisung dauert ein bis drei Tage. Sag uns, wenn sie unterwegs ist, dann wird solange nichts abgeschaltet.', 'Una transferencia tarda de uno a tres días. Avísanos cuando la envíes y, mientras tanto, no se apagará nada.', 'Un virement prend un à trois jours. Dis-nous quand il est parti, et rien ne sera coupé entre-temps.', 'Перевод идёт от одного до трёх дней. Сообщите, когда отправите, и мы пока ничего не отключим.', '转账需要一到三天。汇出后请告诉我们，在此期间不会停用任何服务。'),
'sent': ('I sent it', 'أرسلته', 'Ist unterwegs', 'Ya lo envié', 'C’est envoyé', 'Деньги отправлены', '我已汇出'),
'waiting': ('You sent the money on :day. As soon as it arrives, this bill is paid.', 'أبلغتنا بإرسال المبلغ في :day. ستُدفع هذه الفاتورة فور وصوله.', 'Du hast das Geld am :day geschickt. Sobald es da ist, ist diese Rechnung bezahlt.', 'Enviaste el dinero el :day. En cuanto llegue, esta factura quedará pagada.', 'Tu as envoyé l’argent le :day. Dès qu’il arrive, cette facture est payée.', 'Вы отправили деньги :day. Как только они придут, счёт будет оплачен.', '您于 :day 汇出款项。到账后此账单即视为已付。'),
}
here = os.path.dirname(os.path.abspath(__file__)) + '/BloxentBank/lang/'
for at, l in enumerate(L):
    os.makedirs(here + l, exist_ok=True)
    lines = [f"    '{key}' => '{said[at]}'," for key, said in W.items() if len(said) == 7 and "'" not in said[at]]
    assert len(lines) == len(W), (l, [k for k, s in W.items() if len(s) != 7 or "'" in s[at]])
    open(here + l + '/t.php', 'w', encoding='utf8', newline='\n').write("<?php\n\nreturn [\n" + '\n'.join(lines) + "\n];\n")
print(len(W), 'words')
