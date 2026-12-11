package id.al.musaadah.akidah;

import android.app.Activity;
import android.graphics.Bitmap;
import android.graphics.pdf.PdfRenderer;
import android.os.Bundle;
import android.os.ParcelFileDescriptor;
import android.view.Gravity;
import android.widget.Button;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import java.io.File;

public class OfflinePdfActivity extends Activity {
    private PdfRenderer renderer;
    private ParcelFileDescriptor descriptor;
    private ImageView image;
    private TextView label;
    private Button previous;
    private Button next;
    private ScrollView scroll;
    private int page;
    private Bitmap bitmap;

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        LinearLayout root = new LinearLayout(this);
        root.setOrientation(LinearLayout.VERTICAL);
        LinearLayout controls = new LinearLayout(this);
        previous = new Button(this);
        previous.setText("Sebelumnya");
        next = new Button(this);
        next.setText("Berikutnya");
        label = new TextView(this);
        label.setGravity(Gravity.CENTER);
        controls.addView(previous);
        controls.addView(label,new LinearLayout.LayoutParams(0,-1,1));
        controls.addView(next);
        root.addView(controls);
        scroll = new ScrollView(this);
        image = new ImageView(this);
        image.setAdjustViewBounds(true);
        image.setScaleType(ImageView.ScaleType.FIT_CENTER);
        scroll.addView(image);
        root.addView(scroll,new LinearLayout.LayoutParams(-1,0,1));
        setContentView(root);
        try {
            descriptor = ParcelFileDescriptor.open(new File(getIntent().getStringExtra("file")),ParcelFileDescriptor.MODE_READ_ONLY);
            renderer = new PdfRenderer(descriptor);
            descriptor = null;
            page = state == null ? 0 : state.getInt("page");
            previous.setOnClickListener(view -> { page--; render(); });
            next.setOnClickListener(view -> { page++; render(); });
            render();
        } catch (Exception error) { label.setText("PDF gagal dibuka"); }
    }

    private void render() {
        if (renderer == null || renderer.getPageCount() == 0) return;
        page = Math.max(0,Math.min(page,renderer.getPageCount()-1));
        try (PdfRenderer.Page sheet = renderer.openPage(page)) {
            int width = Math.min(1600,getResources().getDisplayMetrics().widthPixels);
            int height = Math.min(2400,Math.max(1, Math.round((float) width * sheet.getHeight() / sheet.getWidth())));
            Bitmap result = Bitmap.createBitmap(width,height,Bitmap.Config.ARGB_8888);
            result.eraseColor(android.graphics.Color.WHITE);
            sheet.render(result,null,null,PdfRenderer.Page.RENDER_MODE_FOR_DISPLAY);
            Bitmap old = bitmap;
            bitmap = result;
            image.setImageBitmap(result);
            if (old != null) old.recycle();
            scroll.scrollTo(0,0);
            label.setText((page+1) + " / " + renderer.getPageCount());
            previous.setEnabled(page > 0);
            next.setEnabled(page < renderer.getPageCount()-1);
        } catch (Exception error) { label.setText("Halaman gagal dibuka"); }
    }

    @Override
    protected void onSaveInstanceState(Bundle out) {
        out.putInt("page",page);
        super.onSaveInstanceState(out);
    }

    @Override
    protected void onDestroy() {
        if (renderer != null) renderer.close();
        if (descriptor != null) try { descriptor.close(); } catch (Exception ignored) { }
        if (bitmap != null) bitmap.recycle();
        super.onDestroy();
    }
}
