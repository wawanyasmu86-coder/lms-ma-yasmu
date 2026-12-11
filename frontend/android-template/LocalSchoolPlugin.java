package id.al.musaadah.akidah;

import android.app.Activity;
import android.content.ClipData;
import androidx.core.content.FileProvider;
import androidx.activity.result.ActivityResult;
import android.content.Intent;
import android.content.Context;
import android.net.ConnectivityManager;
import android.net.Network;
import android.net.NetworkCapabilities;
import android.net.Uri;
import android.util.Base64;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.database.sqlite.SQLiteStatement;

import com.getcapacitor.JSArray;
import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import com.getcapacitor.annotation.ActivityCallback;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.File;
import java.io.FileOutputStream;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.DatagramPacket;
import java.net.DatagramSocket;
import java.net.HttpURLConnection;
import java.net.Inet4Address;
import java.net.InetAddress;
import java.net.InterfaceAddress;
import java.net.NetworkInterface;
import java.net.SocketTimeoutException;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.util.Collections;
import java.util.HashSet;
import java.util.Set;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import java.util.regex.Pattern;

@CapacitorPlugin(name = "LocalSchool")
public class LocalSchoolPlugin extends Plugin {
    private final ExecutorService database = Executors.newSingleThreadExecutor();
    private final ExecutorService imports = Executors.newSingleThreadExecutor();
    private final ExecutorService network = Executors.newSingleThreadExecutor();
    private static final long MAX_MEDIA = 150L * 1024 * 1024;
    private static final Pattern UUID = Pattern.compile("[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}");
    private static final Pattern HASH = Pattern.compile("[a-f0-9]{64}");
    private SQLiteDatabase db;

    private SQLiteDatabase connection() {
        if (db == null || !db.isOpen()) {
            db = getContext().openOrCreateDatabase("akidah_ma.db", 0, null);
            db.enableWriteAheadLogging();
        }
        return db;
    }

    @PluginMethod
    public void execute(PluginCall call) {
        database.execute(() -> {
            try {
                JSONArray statements = call.getArray("statements");
                if (statements == null) throw new IllegalArgumentException("Pernyataan SQLite tidak tersedia.");
                SQLiteDatabase sql = connection();
                sql.beginTransaction();
                try {
                    for (int i = 0; i < statements.length(); i++) {
                        JSONObject row = statements.getJSONObject(i);
                        try (SQLiteStatement statement = sql.compileStatement(row.getString("sql"))) {
                            JSONArray args = row.optJSONArray("args");
                            if (args != null) for (int j = 0; j < args.length(); j++) {
                                if (args.isNull(j)) statement.bindNull(j + 1);
                                else if (args.get(j) instanceof Number) statement.bindLong(j + 1, args.getLong(j));
                                else statement.bindString(j + 1, args.getString(j));
                            }
                            statement.execute();
                        }
                    }
                    sql.setTransactionSuccessful();
                } finally { sql.endTransaction(); }
                call.resolve();
            } catch (Exception error) { call.reject("Transaksi SQLite gagal.", error); }
        });
    }

    @PluginMethod
    public void query(PluginCall call) {
        database.execute(() -> {
            try {
                JSONArray args = call.getArray("args", new JSArray());
                String[] bindings = new String[args.length()];
                for (int i = 0; i < args.length(); i++) bindings[i] = args.getString(i);
                JSArray rows = new JSArray();
                try (Cursor cursor = connection().rawQuery(call.getString("sql"), bindings)) {
                    while (cursor.moveToNext()) {
                        JSObject row = new JSObject();
                        for (int i = 0; i < cursor.getColumnCount(); i++) {
                            String key = cursor.getColumnName(i);
                            if (cursor.isNull(i)) row.put(key, JSONObject.NULL);
                            else if (cursor.getType(i) == Cursor.FIELD_TYPE_INTEGER) row.put(key, cursor.getLong(i));
                            else row.put(key, cursor.getString(i));
                        }
                        rows.put(row);
                    }
                }
                call.resolve(new JSObject().put("rows", rows));
            } catch (Exception error) { call.reject("Pembacaan SQLite gagal.", error); }
        });
    }

    private Network wifiNetwork() {
        ConnectivityManager manager = (ConnectivityManager) getContext().getSystemService(Context.CONNECTIVITY_SERVICE);
        if (manager == null) return null;
        for (Network candidate : manager.getAllNetworks()) {
            NetworkCapabilities capabilities = manager.getNetworkCapabilities(candidate);
            if (capabilities != null && capabilities.hasTransport(NetworkCapabilities.TRANSPORT_WIFI)) return candidate;
        }
        return null;
    }

    @PluginMethod
    public void wifi(PluginCall call) {
        call.resolve(new JSObject().put("connected",wifiNetwork() != null));
    }

    private URL schoolUrl(String address) throws Exception {
        URL url = new URL(address);
        if (!(url.getProtocol().equals("http") || url.getProtocol().equals("https"))
            || !url.getHost().matches("[0-9.]+") || !InetAddress.getByName(url.getHost()).isSiteLocalAddress()
            || url.getUserInfo() != null || url.getRef() != null) {
            throw new IllegalArgumentException("Alamat sekolah tidak valid.");
        }
        return url;
    }

    private HttpURLConnection connect(URL url, int timeout) throws Exception {
        Network wifi = wifiNetwork();
        if (wifi == null) throw new IllegalStateException("Wi-Fi sekolah tidak tersambung.");
        HttpURLConnection connection = (HttpURLConnection) wifi.openConnection(url);
        connection.setInstanceFollowRedirects(false);
        connection.setConnectTimeout(timeout);
        connection.setReadTimeout(timeout);
        return connection;
    }

    @PluginMethod
    public void jsonRequest(PluginCall call) {
        network.execute(() -> {
            HttpURLConnection connection = null;
            try {
                URL url = schoolUrl(call.getString("url",""));
                if (!url.getPath().startsWith("/api/")) throw new IllegalArgumentException("Rute API tidak valid.");
                connection = connect(url,call.getInt("timeout",3500));
                connection.setRequestMethod(call.getString("method","GET"));
                connection.setRequestProperty("Accept","application/json");
                String token = call.getString("token","");
                if (HASH.matcher(token).matches()) connection.setRequestProperty("Authorization","Bearer " + token);
                JSObject payload = call.getObject("data");
                if (payload != null) {
                    connection.setDoOutput(true);
                    connection.setRequestProperty("Content-Type","application/json");
                    try (OutputStream output = connection.getOutputStream()) {
                        output.write(payload.toString().getBytes(StandardCharsets.UTF_8));
                    }
                }
                int status = connection.getResponseCode();
                Object data = JSONObject.NULL;
                try (InputStream input = status >= 400 ? connection.getErrorStream() : connection.getInputStream()) {
                    if (input != null) {
                        ByteArrayOutputStream buffer = new ByteArrayOutputStream();
                        byte[] block = new byte[16384];
                        int count;
                        while ((count = input.read(block)) >= 0) {
                            if (buffer.size() + count > 32 * 1024 * 1024) throw new IllegalStateException("Respons sekolah terlalu besar.");
                            buffer.write(block,0,count);
                        }
                        String body = buffer.toString(StandardCharsets.UTF_8.name());
                        try { data = new org.json.JSONTokener(body).nextValue(); }
                        catch (Exception ignored) { }
                    }
                }
                call.resolve(new JSObject().put("status",status).put("data",data));
            } catch (Exception error) { call.reject("Koneksi ke server sekolah gagal.",error); }
            finally { if (connection != null) connection.disconnect(); }
        });
    }

    @PluginMethod
    public void discover(PluginCall call) {
        network.execute(() -> {
            String expected = call.getString("school", "");
            try (DatagramSocket socket = new DatagramSocket()) {
                Network wifi = wifiNetwork();
                if (wifi == null) throw new IllegalStateException("Wi-Fi sekolah tidak tersambung.");
                wifi.bindSocket(socket);
                socket.setBroadcast(true);
                Set<InetAddress> targets = new HashSet<>();
                targets.add(InetAddress.getByName("255.255.255.255"));
                for (NetworkInterface adapter : Collections.list(NetworkInterface.getNetworkInterfaces())) {
                    for (InterfaceAddress address : adapter.getInterfaceAddresses()) {
                        if (address.getBroadcast() != null) targets.add(address.getBroadcast());
                    }
                }
                byte[] request = "AKIDAH-DISCOVER-1".getBytes(StandardCharsets.US_ASCII);
                for (InetAddress target : targets) {
                    try { socket.send(new DatagramPacket(request, request.length, target, 45881)); }
                    catch (Exception ignored) { }
                }
                JSArray servers = new JSArray();
                Set<String> seen = new HashSet<>();
                long deadline = android.os.SystemClock.elapsedRealtime() + 1600;
                while (android.os.SystemClock.elapsedRealtime() < deadline) {
                    socket.setSoTimeout((int) Math.max(1, deadline - android.os.SystemClock.elapsedRealtime()));
                    byte[] bytes = new byte[128];
                    DatagramPacket packet = new DatagramPacket(bytes, bytes.length);
                    try { socket.receive(packet); } catch (SocketTimeoutException finished) { break; }
                    if (!(packet.getAddress() instanceof Inet4Address) || !packet.getAddress().isSiteLocalAddress()) continue;
                    String[] fields = new String(bytes, 0, packet.getLength(), StandardCharsets.US_ASCII).split(" ");
                    if (fields.length != 3 || !fields[0].equals("AKIDAH-1") || !UUID.matcher(fields[1]).matches()
                        || !fields[2].matches("[0-9]{1,5}") || (!expected.isEmpty() && !expected.equals(fields[1]))) continue;
                    int port = Integer.parseInt(fields[2]);
                    if (port < 1 || port > 65535) continue;
                    String origin = "http://" + packet.getAddress().getHostAddress() + ":" + port;
                    if (seen.add(origin)) servers.put(new JSObject().put("url", origin).put("school", fields[1]));
                }
                call.resolve(new JSObject().put("servers", servers));
            } catch (Exception error) { call.reject("Penemuan server gagal.", error); }
        });
    }

    private String extension(String mime) {
        switch (mime) {
            case "image/png": return ".png";
            case "image/jpeg": return ".jpg";
            case "image/webp": return ".webp";
            case "application/pdf": return ".pdf";
            case "video/mp4": return ".mp4";
            default: throw new IllegalArgumentException("Jenis berkas tidak didukung.");
        }
    }

    private File mediaFile(String hash, String mime) {
        if (!HASH.matcher(hash).matches()) throw new IllegalArgumentException("Identitas berkas tidak valid.");
        return new File(new File(getContext().getFilesDir(), "learning-media"), hash + extension(mime));
    }

    @PluginMethod
    public void availableMedia(PluginCall call) {
        network.execute(() -> {
            try {
                JSONArray items = call.getArray("items");
                JSObject paths = new JSObject();
                for (int i = 0; i < items.length(); i++) {
                    JSONObject item = items.getJSONObject(i);
                    String hash = item.getString("sha256");
                    File file = mediaFile(hash,item.getString("mime"));
                    if (file.isFile()) paths.put(hash, "file://" + file.getAbsolutePath());
                }
                call.resolve(new JSObject().put("paths", paths));
            } catch (Exception error) { call.reject("Daftar media lokal gagal dibaca.", error); }
        });
    }

    @PluginMethod
    public void downloadMedia(PluginCall call) {
        network.execute(() -> {
            HttpURLConnection connection = null;
            File partial = null;
            try {
                String hash = call.getString("hash", "");
                String mediaId = call.getString("id", "");
                String token = call.getString("token", "");
                long expected = Long.parseLong(call.getString("bytes", "0"));
                URL origin = schoolUrl(call.getString("origin", ""));
                if (!UUID.matcher(mediaId).matches() || !HASH.matcher(token).matches() || expected < 1 || expected > MAX_MEDIA
                    || !(origin.getProtocol().equals("http") || origin.getProtocol().equals("https"))
                    || !origin.getHost().matches("[0-9.]+")
                    || !InetAddress.getByName(origin.getHost()).isSiteLocalAddress()) {
                    throw new IllegalArgumentException("Unduhan tidak valid.");
                }
                File file = mediaFile(hash,call.getString("mime",""));
                if (!file.isFile() || file.length() != expected) {
                    if (!file.getParentFile().isDirectory() && !file.getParentFile().mkdirs()) {
                        throw new IllegalStateException("Penyimpanan media tidak tersedia.");
                    }
                    partial = File.createTempFile("media-", ".partial", file.getParentFile());
                    URL remote = new URL(origin, "/api/media/" + mediaId);
                    connection = connect(remote,12000);
                    connection.setRequestProperty("Authorization", "Bearer " + token);
                    if (connection.getResponseCode() != 200) throw new IllegalStateException("Berkas media belum tersedia.");
                    MessageDigest digest = MessageDigest.getInstance("SHA-256");
                    long size = 0;
                    try (InputStream input = connection.getInputStream(); FileOutputStream output = new FileOutputStream(partial)) {
                        byte[] buffer = new byte[65536];
                        int n;
                        while ((n = input.read(buffer)) != -1) {
                            size += n;
                            if (size > expected) throw new IllegalStateException("Ukuran media berbeda.");
                            digest.update(buffer, 0, n);
                            output.write(buffer, 0, n);
                        }
                        output.getFD().sync();
                    }
                    StringBuilder checksum = new StringBuilder();
                    for (byte b : digest.digest()) checksum.append(String.format(java.util.Locale.ROOT, "%02x", b & 0xff));
                    if (size != expected || !checksum.toString().equals(hash) || !partial.renameTo(file)) {
                        throw new IllegalStateException("Media belum lolos pemeriksaan integritas.");
                    }
                }
                call.resolve(new JSObject().put("path", "file://" + file.getAbsolutePath()));
            } catch (Exception error) { call.reject("Unduhan media gagal.", error); }
            finally {
                if (connection != null) connection.disconnect();
                if (partial != null && partial.isFile()) partial.delete();
            }
        });
    }

    @PluginMethod
    public void saveReport(PluginCall call) {
        String filename = reportName(call);
        if (filename == null) { call.reject("Nama berkas hasil tidak valid."); return; }
        Intent intent = new Intent(Intent.ACTION_CREATE_DOCUMENT);
        intent.addCategory(Intent.CATEGORY_OPENABLE);
        intent.setType(reportMime(filename));
        intent.putExtra(Intent.EXTRA_TITLE, filename);
        startActivityForResult(call, intent, "backupSelected");
    }

    @PluginMethod
    public void shareReport(PluginCall call) {
        String filename = reportName(call);
        if (filename == null) { call.reject("Nama berkas hasil tidak valid."); return; }
        imports.execute(() -> {
            try {
                File folder = new File(getContext().getCacheDir(), "assessment-reports");
                if (!folder.isDirectory() && !folder.mkdirs()) throw new IllegalStateException("Folder laporan tidak tersedia.");
                File file = new File(folder, filename);
                try (FileOutputStream stream = new FileOutputStream(file)) { stream.write(reportBytes(call)); }
                Uri uri = FileProvider.getUriForFile(getContext(), getContext().getPackageName() + ".fileprovider", file);
                Intent send = new Intent(Intent.ACTION_SEND);
                send.setType(reportMime(filename));
                send.putExtra(Intent.EXTRA_STREAM, uri);
                send.setClipData(ClipData.newRawUri(filename, uri));
                send.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
                getActivity().runOnUiThread(() -> {
                    try { getActivity().startActivity(Intent.createChooser(send, "Bagikan hasil asesmen")); call.resolve(); }
                    catch (Exception error) { call.reject("Tidak ada aplikasi untuk membagikan hasil.", error); }
                });
            } catch (Exception error) { call.reject("Berkas hasil gagal dibagikan.", error); }
        });
    }

    private String reportName(PluginCall call) {
        String value = call.getString("filename", "");
        return value.matches("hasil-asesmen-[0-9a-f-]{36}\\.(pdf|json)") ? value : null;
    }

    private String reportMime(String filename) {
        return filename.endsWith(".pdf") ? "application/pdf" : "application/json";
    }

    private byte[] reportBytes(PluginCall call) {
        String content = call.getString("data", "");
        if (Boolean.TRUE.equals(call.getBoolean("base64", false))) return Base64.decode(content, Base64.DEFAULT);
        return content.getBytes(StandardCharsets.UTF_8);
    }

    @PluginMethod
    public void saveBackup(PluginCall call) {
        Intent intent = new Intent(Intent.ACTION_CREATE_DOCUMENT);
        intent.addCategory(Intent.CATEGORY_OPENABLE);
        intent.setType("application/json");
        intent.putExtra(Intent.EXTRA_TITLE, call.getString("filename", "akidah-murid.json"));
        startActivityForResult(call, intent, "backupSelected");
    }

    @ActivityCallback
    private void backupSelected(PluginCall call, ActivityResult result) {
        if (call == null) return;
        if (result.getResultCode() != Activity.RESULT_OK || result.getData() == null || result.getData().getData() == null) {
            call.resolve(new JSObject().put("saved",false));
            return;
        }
        network.execute(() -> {
            try (OutputStream stream = getContext().getContentResolver().openOutputStream(result.getData().getData(),"wt")) {
                if (stream == null) throw new IllegalStateException("Folder tujuan tidak dapat dibuka.");
                stream.write(reportBytes(call));
                stream.flush();
                call.resolve(new JSObject().put("saved",true));
            } catch (Exception error) { call.reject("Cadangan gagal disimpan.",error); }
        });
    }

    private ImportedMaterials importedMaterials(PluginCall call) {
        return new ImportedMaterials(getContext().getFilesDir(), call.getInt("grade", 0));
    }

    @PluginMethod
    public void listImportedMaterials(PluginCall call) {
        imports.execute(() -> {
            try { call.resolve(new JSObject().put("items", importedMaterials(call).list())); }
            catch (Exception error) { call.reject("Materi di HP gagal dibaca.", error); }
        });
    }

    @PluginMethod
    public void importMaterial(PluginCall call) {
        Intent intent = new Intent(Intent.ACTION_OPEN_DOCUMENT);
        intent.addCategory(Intent.CATEGORY_OPENABLE);
        intent.setType("*/*");
        intent.putExtra(Intent.EXTRA_MIME_TYPES, ImportedMaterials.MIME_TYPES);
        intent.putExtra(Intent.EXTRA_LOCAL_ONLY, true);
        startActivityForResult(call, intent, "materialSelected");
    }

    @ActivityCallback
    private void materialSelected(PluginCall call, ActivityResult result) {
        if (call == null) return;
        Uri uri = result.getData() == null ? null : result.getData().getData();
        if (result.getResultCode() != Activity.RESULT_OK || uri == null) {
            call.resolve(new JSObject().put("status", "cancelled"));
            return;
        }
        imports.execute(() -> {
            try {
                boolean saved = importedMaterials(call).copy(getContext().getContentResolver(), uri);
                call.resolve(new JSObject().put("status", saved ? "saved" : "duplicate"));
            } catch (java.io.IOException error) {
                call.reject(error.getMessage(), error);
            } catch (Exception error) {
                call.reject("Materi gagal diimpor. Pastikan file sudah tersimpan di HP.", error);
            }
        });
    }

    private void showPdf(PluginCall call, File file) {
        Intent intent = new Intent(getContext(), OfflinePdfActivity.class);
        intent.putExtra("file",file.getAbsolutePath());
        getActivity().startActivity(intent);
        call.resolve();
    }

    @PluginMethod
    public void openImportedPdf(PluginCall call) {
        try { showPdf(call, importedMaterials(call).pdf(call.getString("id", ""))); }
        catch (Exception error) { call.reject("PDF dari HP gagal dibuka.", error); }
    }

    @PluginMethod
    public void openPdf(PluginCall call) {
        try {
            File file = mediaFile(call.getString("hash", ""),"application/pdf");
            if (!file.isFile()) throw new IllegalArgumentException("PDF belum diunduh.");
            showPdf(call, file);
        } catch (Exception error) { call.reject("PDF gagal dibuka.",error); }
    }
}
