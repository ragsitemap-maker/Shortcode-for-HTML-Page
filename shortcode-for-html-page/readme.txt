=== Shortcode for HTML Page ===
Requires at least: 6.6
Requires PHP: 7.4
Stable tag: 0.7.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Tags: shortcode, html

上傳 HTML 檔案，使用獨立 shortcode 將內容嵌入 WordPress 頁面。

== Description ==
後台「工具 → Shortcode for HTML」提供多檔上傳、分頁列表、獨立項目名稱與列內儲存、複製 shortcode、更新原檔、下載及永久刪除；與 Shortcode Rank Math 同時存在時，排在其正上方。
Copy Shortcode 欄目前只提供 HTML 按鈕，複製直接嵌入 shortcode，不顯示實際短代碼。HTML Fix 與 iframe 按鈕及管理頁說明已移除；已放入頁面的舊 shortcode 保留相容。

== Installation ==
1. 將 shortcode-for-html-page 目錄放入 wp-content/plugins/，或上傳本專案產生的安裝 ZIP。
2. 啟用 Shortcode for HTML Page。
3. 開啟「工具 → Shortcode for HTML」，選取 UTF-8 .html/.htm 檔案並上傳。
4. 點 HTML 複製 [sfhp_html_inline id="123"]，貼到短代碼區塊、傳統編輯器或支援 shortcode 的頁面編輯器元件。

== Frequently Asked Questions ==
= 如何整理分類分頁？ =
檔案庫提供「全部」「未分類」與自訂分類。點 tab 列右側圓框「+」展開表單並建立分頁，將滑鼠移到自訂分頁，分頁加寬並顯示右側留白的鉛筆，點擊可修改名稱或移除；分類名稱為 1–60 字，不能重名。
一般點擊分類與頁碼只更新檔案庫，不重載整頁；每次最多20筆、不預載HTML原文。
每列在操作欄按無框「分類」按鈕，在按鈕下方開啟浮動選單，再選擇分類並按「移動」；上傳時可直接選分類。每項僅屬一個分類，未指派的舊項目保留在未分類。
移除分類會保留其中所有 HTML 項目並移回未分類，原 ID、shortcode、檔案時間與來源不變。分類管理需要 manage_options。

= 舊的 HTML Fix / iframe 還能使用嗎？ =
目前管理頁只提供 HTML 按鈕；HTML Fix 和 iframe 的按鈕入口已移除。
為保護已放入頁面的內容，既有 [sfhp_html_inline id="123" overflow_fix="yes"] 和 [sfhp_html id="123"] 保留原本行為，使用相同 ID 與來源，更新原檔仍有效；沒有刪除資料或新增停用設定。

= 既有 HTML Fix shortcode 的相容行為 =
既有 [sfhp_html_inline id="123" overflow_fix="yes"] 維持以下行為；目前沒有複製按鈕。只在含這個有效 shortcode 的頁面，且視窗寬度小於或等於 1024px 時，將 html 的 overflow-x 設為 visible!important，抵銷部分主題的 overflow-x:hidden 規則。
html 是整頁共用根元素，所以同頁其他區塊也會受到這個根元素規則影響；其他頁面、一般 HTML、iframe 和超過 1024px 時保持原有規則。
此選項不修改 HTML 原檔，也不更動 body、overflow-y 或其他祖先容器。需要支援 CSS :has() 的現代瀏覽器；不保證處理所有主題的 sticky 或捲動問題。

= 直接嵌入需要注意什麼？ =
請只上傳可信任的 HTML。直接模式的 CSS/JS 可影響整個網站頁面，與網站共用 DOM 與瀏覽器環境。
建議使用 HTML 片段，避免整份文件的 html/head/body 標記、全域樣式或 metadata 影響宿主頁面。
外掛保留原文與執行順序，不重寫 ID、不自動隔離 CSS、不執行 PHP 或檔案內的其他 shortcode。同一頁重複嵌入相同 ID 的內容可能產生元素 ID 或腳本衝突，需由 HTML 自行支援多實例。
外部圖片、字型和腳本依 HTML 載入；主機 CSP 或素材存取政策可能限制效果。第三方頁面編輯器的編輯中預覽可能與已發布頁面不同。

= 可以一起上傳圖片或資料夾嗎？ =
目前只接受 HTML。圖片、CSS、JS 請內嵌，或改用完整網址；相對路徑不代表原本的本機資料夾。

= 既有 iframe 的高度設定 =
iframe 預設自動調整，初始 600px；範圍 100–20000px。直接模式高度由 HTML/CSS 和所在頁面決定，不使用這些參數。
使用 [sfhp_html id="123" height="800" auto_height="no"] 固定為 800px。
使用 vh、高度依賴視窗大小的 HTML，建議使用固定高度，避免循環增高。

= 項目名稱如何修改？ =
新上傳的項目名稱預設使用檔名（不含最後副檔名）。點名稱右側的鉛筆，在帶入現有名稱的輸入框修改後按 Save，即可只儲存該列，不需重新載入整頁；Enter 也可儲存，Escape 放棄未儲存的修改。
項目名稱為 1–255 字的純文字，僅供後台辨識。改名不會變更檔名、檔案更新時間、原始 HTML、下載檔名或 shortcode；後續更換不同檔名仍保留項目名稱。
舊版未命名資料先以目前檔名推導顯示，首次更新檔案時會保留更新前的項目名稱。儲存失敗保留輸入，可重試。

= 如何更新檔案？ =
在該列的操作欄點「更新」，於按鈕下方浮動選單選取替換的 .html/.htm 後點「上傳更新」。選單不推動其他按鈕，可點外部或按 Escape 關閉。檔案 ID 和兩種 shortcode 都不變，前台頁面不必修改。
更新會替換內容、檔名、大小及更新時間；驗證失敗保留原檔。新檔名可與舊檔不同，但仍屬同一記錄。
替換是永久操作，若需保留舊版，請先點「下載」。網站若有頁面或 CDN 快取，更新後仍需清除相關快取。

= 如何下載原檔？ =
點該列「下載」，即可取得目前儲存的完整 HTML 原文；不含外掛額外加入的 iframe/helper。
下載採登入管理員專用附件，不會在瀏覽器中執行 HTML。更新檔案後下載即為新版本。

= 誰可以上傳或更新？ =
上傳與更新需要 manage_options 和 unfiltered_html；多站台通常需超級管理員。下載與修改項目名稱需 manage_options；名稱為純文字，不需要 unfiltered_html。
每次最多 20 份、單檔最多 5 MiB，仍受主機 PHP request/upload 限制。
重名檔案會取得不同 ID，不會覆寫。

= 資料會公開嗎？停用會刪除嗎？ =
嵌入頁面的 HTML 可由訪客讀取，請勿上傳秘密。資料存於 WordPress 資料庫，沒有公開 HTML 檔案。
停用或解除安裝保留資料；請先在檔案庫逐列刪除要永久移除的項目。
刪除後請清除 WordPress/CDN 的頁面快取，避免已快取的舊頁面繼續顯示。

== Changelog ==

= 0.7.1 =
* 切換分類/頁碼時不再以載入文字撐開版面。
* 移除名稱連結的局部焦點框；鍵盤操作改以整個TAB輪廓提示焦點，保留鉛筆編輯入口。

= 0.7.0 =
* 分類與列表頁碼在同一頁按需更新，不重新載入整個後台；保留瀏覽器上一頁/下一頁。
* 每頁仍最多20筆，不預載HTML原文；連線失敗可重試，快速切換避免過時回應覆蓋。

= 0.6.6 =
* 縮小自訂分類標題與鉛筆之間的空白，保留鉛筆右側留白與 hover/鍵盤/觸控操作。

= 0.6.5 =
* 自訂分類分頁平常隱藏鉛筆，hover或鍵盤聚焦時加寬顯示，圖示右側留白。
* 觸控裝置保留可直接點擊的編輯入口。

= 0.6.4 =
* 更新選檔表單改為按鈕下方浮動選單，不推動其他操作按鈕。
* 分類與更新共用定位及原生關閉/互斥行為，原換檔與權限規則保持。

= 0.6.3 =
* 分類控制改成按鈕下方的浮動選單，不推動其他操作按鈕；分類按鈕移除邊框。
* 選單可由外部點擊或 Escape 關閉，並跟隨捲動及視窗尺寸定位。

= 0.6.2 =
* 每列分類選單與移動控制移到操作欄，預設收在「分類」按鈕內，點擊才展開。

= 0.6.1 =
* 新增分類入口移至 tab 列右側，改為圓形邊框加號；點擊展開原名稱表單。

= 0.6.0 =
* HTML 檔案庫新增自訂分類分頁，可新增、編輯名稱及移除。
* 每列可移動分類，上傳可指定分類；移除分類只將項目移回未分類，保留原檔及 shortcode。

= 0.5.2 =
* 項目名稱優先分配欄寬、完整單行顯示，鉛筆保持同列；檔案名稱可換行，窄螢幕使用表格橫向捲動。
= 0.5.1 =
* 管理列表移除 HTML Fix / iframe 按鈕與相關說明，只保留 HTML 並縮減複製欄寬。
* 已放置的 shortcode 保留相容，項目名稱與檔案操作不變。

= 0.5.0 =
* 新增獨立項目名稱欄，首次取不含副檔名的檔名，後續替換檔案仍保留。
* 鉛筆可展開列內輸入框與 Save，使用授權 AJAX 只更新該列；失敗保留輸入供重試。

= 0.4.1 =
* 複製欄位標題改為 Copy Shortcode，三個按鈕簡化為 HTML、HTML Fix、iframe。

= 0.4.0 =
* 新增 Copy HTML Fix 與 overflow_fix="yes"，在選用頁面的 1024px 以下抵銷 html overflow-x:hidden。
* 原直接嵌入及 iframe 保持預設行為，三個複製按鈕同列，原始 HTML 與檔案 ID 不變。

= 0.3.1 =
* 精簡 Shortcode 欄位，隱藏實際文字；Copy HTML 與 Copy iframe 同列顯示。
* 更新、下載與刪除改為橫排，保留原 ID、兩種 shortcode 與既有操作。

= 0.3.0 =
* 每列增加更新與下載；更新保留原 ID 與兩種 shortcode，下載提供目前儲存的原始 HTML。
* 同步更新檔名、大小與更新時間，驗證失敗保留舊內容。

= 0.2.0 =
* 新增 sfhp_html_inline 直接嵌入；列表每份檔案提供兩種 shortcode 與各自的複製按鈕。
* 保留原 sfhp_html iframe 行為，兩種共用既有檔案。

= 0.1.1 =
* 管理入口移至工具，選單名稱為 Shortcode for HTML，位於 Shortcode Rank Math 正上方。

= 0.1.0 =
* 首版：多檔上傳、檔案列表、複製、刪除、隔離 shortcode 嵌入與自動高度。
